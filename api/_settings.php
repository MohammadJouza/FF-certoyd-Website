<?php
declare(strict_types=1);
if (!defined('CERTOYD_CMS_ENTRY')) { http_response_code(404); exit; }

/*
 * Primary cPanel domain: leave this empty and store certoyd-blog-data next
 * to public_html (not inside it).
 * Add-on/subdomain: set the absolute server path to the private directory
 * outside ALL public document roots, e.g. /home/ACCOUNT/certoyd-blog-data.
 * No credentials or setup code belong in this file.
 */
return ['private_directory' => ''];
