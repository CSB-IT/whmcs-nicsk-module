#!/usr/bin/env bash
#
# Generates a self-signed TLS client certificate for the SK-NIC EPP server.
# SK-NIC requires one for EPP; upload the .crt in the Registrar Console (Settings -> SSL Certificates)
# of the account that will use it. See docs/certificates.md.
#
# Usage: bin/generate-cert.sh NAME --dir DIR [--group GROUP] [--days N] [--force] [--inside-module]
#   NAME     short label, a-z 0-9 and -, e.g. prod or ote
#   --dir    output directory, required: outside the web root (e.g. /etc/whmcs/nicsk)
#   --group  group of the PHP process (e.g. www-data): key and .pem become GROUP-readable, mode 640
#   --days   validity in days (default 730)
#   --force  overwrite existing files of the same name
#   --inside-module  allow DIR inside the module (only for a development copy: the module is in the
#                    web root, and its .htaccess protects nothing on nginx or with AllowOverride None)
#
# Writes DIR/nicsk-NAME-client.{key,crt,pem}: the private key (mode 600, or 640 with --group),
# the public certificate to upload, and certificate + key in one file.

set -euo pipefail

usage() {
    sed -n '3,18p' "$0" | sed 's/^# \{0,1\}//'
}

name=""
days=730
dir=""
group=""
force=0
inside=0
module="$(cd "$(dirname "$0")/.." && pwd -P)"

while [ $# -gt 0 ]; do
    case "$1" in
        -h|--help) usage; exit 0 ;;
        --days) days="${2:-}"; shift 2 ;;
        --days=*) days="${1#*=}"; shift ;;
        --dir) dir="${2:-}"; shift 2 ;;
        --dir=*) dir="${1#*=}"; shift ;;
        --group) group="${2:-}"; shift 2 ;;
        --group=*) group="${1#*=}"; shift ;;
        --force) force=1; shift ;;
        --inside-module) inside=1; shift ;;
        -*) echo "Unknown option: $1" >&2; usage >&2; exit 2 ;;
        *) [ -z "$name" ] || { echo "Only one NAME is allowed." >&2; exit 2; }; name="$1"; shift ;;
    esac
done

if [ -z "$name" ]; then
    usage >&2
    exit 2
fi
if ! [[ "$name" =~ ^[a-z0-9]([a-z0-9-]*[a-z0-9])?$ ]]; then
    echo "NAME may contain only a-z, 0-9 and - (e.g. prod, ote)." >&2
    exit 2
fi
if ! [[ "$days" =~ ^[0-9]+$ ]] || [ "$days" -lt 1 ] || [ "$days" -gt 3650 ]; then
    echo "--days must be between 1 and 3650." >&2
    exit 2
fi
command -v openssl >/dev/null || { echo "openssl is not installed." >&2; exit 2; }
if [ -z "$dir" ]; then
    echo "--dir is required: a folder outside the web root, readable by the PHP user (e.g. /etc/whmcs/nicsk)." >&2
    exit 2
fi
if [ -n "$group" ] && ! getent group "$group" >/dev/null 2>&1 && ! dscl . -read "/Groups/$group" >/dev/null 2>&1; then
    echo "Group $group does not exist." >&2
    exit 2
fi
mkdir -p "$dir"
dir="$(cd "$dir" && pwd -P)"
case "$dir/" in
    "$module"/*)
        if [ "$inside" -eq 0 ]; then
            echo "$dir is inside the module (web root): the private key could be downloaded. Use a folder outside it," >&2
            echo "or --inside-module for a development copy." >&2
            exit 2
        fi
        echo "Warning: writing the key inside the module ($dir); keep this to development copies." >&2
        ;;
esac

base="$dir/nicsk-$name-client"
if [ "$force" -eq 0 ]; then
    for ext in key crt pem; do
        if [ -e "$base.$ext" ]; then
            echo "$base.$ext already exists; use --force to replace it (the old certificate stops matching its key)." >&2
            exit 1
        fi
    done
fi

umask 077

openssl req -x509 -newkey rsa:4096 -sha256 -nodes -days "$days" \
    -keyout "$base.key" -out "$base.crt" \
    -subj "/CN=nicsk-$name-epp-client/O=WHMCS nicsk module" \
    -addext "basicConstraints=critical,CA:FALSE" \
    -addext "keyUsage=critical,digitalSignature,keyEncipherment" \
    -addext "extendedKeyUsage=clientAuth" 2>/dev/null

cat "$base.crt" "$base.key" > "$base.pem"
chmod 600 "$base.key" "$base.pem"
chmod 644 "$base.crt"
if [ -n "$group" ]; then
    chgrp "$group" "$base.key" "$base.pem" "$base.crt"
    chmod 640 "$base.key" "$base.pem"
fi

if [ "$(openssl x509 -in "$base.crt" -noout -pubkey)" != "$(openssl pkey -in "$base.key" -pubout)" ]; then
    echo "The generated key does not match the certificate." >&2
    exit 1
fi

echo "Created:"
echo "  $base.crt  upload this in the Registrar Console (Settings -> SSL Certificates)"
echo "  $base.key  private key, keep on the WHMCS server only"
echo "  $base.pem  certificate + key in one file"
echo
openssl x509 -in "$base.crt" -noout -subject -enddate -fingerprint -sha256 | sed 's/^/  /'
echo
echo "WHMCS settings: Client certificate = $base.crt, Client certificate key = $base.key"
