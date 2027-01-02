<?php

$_LANG['nicsk_legalform'] = "法律形式";
$_LANG['nicsk_legalform_dropdown']['Individual'] = "个人";
$_LANG['nicsk_legalform_dropdown']['Company'] = "公司 / 个体经营者";
$_LANG['nicsk_corpident'] = "公司注册号";
$_LANG['nicsk_corpident_desc'] = "公司注册号（IČO）、官方商业登记册中的编号或欧盟增值税号";
$_LANG['nicsk_birthdate'] = "出生日期";
$_LANG['nicsk_birthdate_desc'] = "个人必填，格式：YYYY-MM-DD";

$_LANG['nicsk_dnssec_title'] = "DNSSEC";
$_LANG['nicsk_dnssec_intro'] = "请在此添加已签名区域的 DS 记录。只要域名至少有一条 DS 记录，注册局就会将其视为已签名。";
$_LANG['nicsk_dnssec_success'] = "DNSSEC 设置已保存。";
$_LANG['nicsk_dnssec_dsrecords'] = "DS 记录";
$_LANG['nicsk_dnssec_none'] = "此域名没有 DS 记录。";
$_LANG['nicsk_dnssec_addrecord'] = "添加 DS 记录";
$_LANG['nicsk_dnssec_keytag'] = "密钥标签（Key Tag）";
$_LANG['nicsk_dnssec_algorithm'] = "算法";
$_LANG['nicsk_dnssec_digesttype'] = "摘要类型（Digest Type）";
$_LANG['nicsk_dnssec_digest'] = "摘要（Digest）";
$_LANG['nicsk_dnssec_create'] = "添加";
$_LANG['nicsk_dnssec_delete'] = "删除";
$_LANG['nicsk_dnssec_confirmdelete'] = "确定要删除此 DS 记录吗？";
$_LANG['nicsk_dnssec_err_keytag'] = "密钥标签必须是 0 到 65535 之间的数字。";
$_LANG['nicsk_dnssec_err_algorithm'] = "不支持的 DNSSEC 算法。";
$_LANG['nicsk_dnssec_err_digesttype'] = "不支持的摘要类型。";
$_LANG['nicsk_dnssec_err_digest'] = "摘要必须是十六进制字符串，且长度须符合其摘要类型的要求。";
$_LANG['nicsk_dnssec_err_notfound'] = "未找到 DS 记录。";

$_LANG['nicsk_error_generic'] = "暂时无法连接域名注册局。请稍后重试。";
$_LANG['nicsk_error_notmanageable'] = "此域名目前无法管理。";
