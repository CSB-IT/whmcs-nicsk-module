<div class="card">
    <div class="card-body">
        <h3 class="card-title">{lang key='nicsk_dnssec_title' defaultValue='DNSSEC'}</h3>

        <p class="text-muted">{lang key='nicsk_dnssec_intro' defaultValue='Add the DS record of your signed zone here. A domain with at least one DS record is signed at the registry.'}</p>

        {if $error}
            <div class="alert alert-danger text-center">{$error|escape}</div>
        {/if}

        {if $success}
            <div class="alert alert-success text-center">{lang key='nicsk_dnssec_success' defaultValue='The DNSSEC settings were saved.'}</div>
        {/if}

        <fieldset class="mb-4">
            <legend><h4>{lang key='nicsk_dnssec_dsrecords' defaultValue='DS records'}</h4></legend>

            {if $ds}
                <table class="table">
                    <thead>
                        <tr>
                            <th>{lang key='nicsk_dnssec_keytag' defaultValue='Key tag'}</th>
                            <th>{lang key='nicsk_dnssec_algorithm' defaultValue='Algorithm'}</th>
                            <th>{lang key='nicsk_dnssec_digesttype' defaultValue='Digest type'}</th>
                            <th>{lang key='nicsk_dnssec_digest' defaultValue='Digest'}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        {foreach $ds as $record}
                            <tr>
                                <td>{$record.keyTag|escape}</td>
                                <td>{$record.alg|escape}</td>
                                <td>{$record.digestType|escape}</td>
                                <td class="text-break">{$record.digest|escape}</td>
                                <td>
                                    <form method="post" action="clientarea.php?action=domaindetails&amp;id={$domainid|escape}&amp;modop=custom&amp;a=dnssec" onsubmit="return confirm(window.nicskConfirmDelete)">
                                        <input type="hidden" name="token" value="{$token|escape}" />
                                        <input type="hidden" name="keytag" value="{$record.keyTag|escape}" />
                                        <input type="hidden" name="algorithm" value="{$record.alg|escape}" />
                                        <input type="hidden" name="digest_type" value="{$record.digestType|escape}" />
                                        <input type="hidden" name="digest" value="{$record.digest|escape}" />
                                        <button class="btn btn-sm btn-default" type="submit" name="task" value="rem" title="{lang key='nicsk_dnssec_delete' defaultValue='Delete'}"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        {/foreach}
                    </tbody>
                </table>
            {else}
                <p>{lang key='nicsk_dnssec_none' defaultValue='This domain has no DS records.'}</p>
            {/if}
        </fieldset>

        <fieldset>
            <legend><h4>{lang key='nicsk_dnssec_addrecord' defaultValue='Add DS record'}</h4></legend>

            <form method="post" action="clientarea.php?action=domaindetails&amp;id={$domainid|escape}&amp;modop=custom&amp;a=dnssec">
                <input type="hidden" name="token" value="{$token|escape}" />
                <div class="row">
                    <div class="col-sm-4">
                        <div class="form-group">
                            <label for="nicskKeytag">{lang key='nicsk_dnssec_keytag' defaultValue='Key tag'}</label>
                            <input name="keytag" type="text" inputmode="numeric" class="form-control" id="nicskKeytag" required>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="form-group">
                            <label for="nicskAlgorithm">{lang key='nicsk_dnssec_algorithm' defaultValue='Algorithm'}</label>
                            <select name="algorithm" class="form-control" id="nicskAlgorithm">
                                <option value="13" selected>13 – ECDSA P-256 / SHA-256</option>
                                <option value="14">14 – ECDSA P-384 / SHA-384</option>
                                <option value="15">15 – Ed25519</option>
                                <option value="16">16 – Ed448</option>
                                <option value="8">8 – RSA / SHA-256</option>
                                <option value="10">10 – RSA / SHA-512</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="form-group">
                            <label for="nicskDigestType">{lang key='nicsk_dnssec_digesttype' defaultValue='Digest type'}</label>
                            <select name="digest_type" class="form-control" id="nicskDigestType">
                                <option value="2" selected>2 – SHA-256</option>
                                <option value="4">4 – SHA-384</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <label for="nicskDigest">{lang key='nicsk_dnssec_digest' defaultValue='Digest'}</label>
                    <textarea name="digest" class="form-control" id="nicskDigest" rows="3" required></textarea>
                </div>
                <p class="text-center">
                    <button type="submit" class="btn btn-primary" name="task" value="add">{lang key='nicsk_dnssec_create' defaultValue='Add'}</button>
                </p>
            </form>
        </fieldset>
    </div>
</div>

<script>
    window.nicskConfirmDelete = {$confirmDeleteJs nofilter};
</script>
