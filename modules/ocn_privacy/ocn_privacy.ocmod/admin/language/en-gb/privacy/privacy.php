<?php
$_['preview_form'] = 'Form';
$_['preview_language'] = 'Storefront language';
$_['preview_off'] = 'The module is disabled.';
$_['preview_disabled'] = 'Consent requests are disabled.';
$_['preview_missing'] = 'Choose a consent page.';
$_['preview_excluded'] = 'This form is not selected in the consent settings.';
$_['preview_test'] = 'Test without consent';
$_['preview_hint'] = 'This sample shows unsaved changes. Testing does not submit any data.';
$_['preview_links'] = 'Linked pages';
$_['tab_version'] = 'Version';
$_['text_theme_version'] = 'Theme version';
$_['text_module_version'] = 'Module version';
$_['text_version_unknown'] = 'Could not determine the version';
$_['text_preview'] = 'Preview';
$_['text_unsaved'] = 'Unsaved changes';
$_['text_discard'] = 'Leave without saving your changes?';
$_['error_save'] = 'Could not save settings. Check your connection and try again.';
$_['button_save_close'] = 'Save and close';

// Heading
$_['heading_title']             = 'OCN: Privacy';

// Text
$_['text_extension']            = 'Extensions';
$_['text_success']              = 'Success: You have modified the privacy settings!';
$_['text_edit']                 = 'Edit Privacy';
$_['text_general']              = 'General';
$_['text_consent']              = 'Personal Data Consent';
$_['text_log']                  = 'Consent Log';
$_['text_opencart']             = 'While the connection is off, the admin sends nothing to opencart.com: the Marketplace and Tools > Upgrade show a notice, and the promotion block in the extension lists is not loaded. Extensions from zip files can still be installed with Extensions > Installer.';
$_['text_consent_info']         = 'Russian law (152-FZ) requires the consent to the processing of personal data to be separate from other documents. The selected forms get a separate checkbox, not checked by default, and are not sent without it. Each consent goes to the log: who, when, from which IP, in which form and to which text. Without a published consent page there is no checkbox. The log is kept when the extension is uninstalled.';
$_['text_cookie_on']            = 'The cookie banner links to the page «%s». Until the visitor clicks Accept all, no analytics extensions are loaded. Necessary only turns them off for a year; the visitor can change this with the link on the cookie page. The page is chosen in <a href="%s">Settings > Option > Cookie Policy</a>.';
$_['text_cookie_off']           = 'The cookie banner is off, and analytics extensions are loaded without the visitor consent. To turn the banner on, choose the cookie page in <a href="%s">Settings > Option > Cookie Policy</a>.';
$_['text_template']             = 'In the Russian Edition the page texts are templates. Replace the data in square brackets and have a lawyer check the texts.';
$_['text_none']                 = ' --- None --- ';
$_['text_all']                  = 'All forms';
$_['text_form_register']        = 'Registration';
$_['text_form_checkout']        = 'Checkout';
$_['text_form_contact']         = 'Contact Us';
$_['text_form_review']          = 'Product Review';
$_['text_form_return']          = 'Product Return';
$_['text_consent_text']         = 'Consent Text';
$_['text_consent_label']        = 'Checkbox label';
$_['text_consent_date']         = 'Text first saved';
$_['text_no_text']              = 'Text not found.';
$_['text_counters']             = 'Foreign Counters';
$_['text_counters_info']        = 'Foreign counters, pixels and tag managers (Google Analytics, Google Tag Manager, Meta Pixel and others) send visitor data — IP address, cookies, page views — abroad. Under article 12 of Russian Federal Law 152-FZ the operator notifies Roskomnadzor before the cross-border transfer starts, and Roskomnadzor may ban or restrict the transfer to countries without adequate protection of personal data. Russian services such as Yandex Metrica are the safer choice.';
$_['text_counters_scope']       = 'Checked: enabled analytics extensions (code, settings and files), store settings, enabled modules, information pages, templates from the theme editor and storefront template files. A service is found by its script address. The dashboard warning uses a daily check, this page checks anew.';
$_['text_counters_none']        = 'No foreign counters found.';
$_['text_counters_alert']       = 'Foreign counters found on the storefront: %s. Sending visitor data abroad requires a notice to Roskomnadzor. <a href="%s" class="alert-link">Details</a>.';
$_['text_counters_hint']        = 'Foreign counters (Google Analytics, Meta Pixel and others) send visitor data abroad, which requires a notice to Roskomnadzor. The storefront check is in the <a href="%s" class="alert-link">privacy settings</a>.';
$_['column_service']            = 'Service';
$_['column_source']             = 'Found in';
$_['text_notice_title']         = 'Connection to opencart.com is off';
$_['text_notice']               = 'This page loads data from opencart.com, and the connection to it is off. You can turn it on in the <a href="%s">privacy settings</a>.';

// Column
$_['column_consent_id']         = 'ID';
$_['column_date_added']         = 'Date';
$_['column_form']               = 'Form';
$_['column_name']               = 'Name';
$_['column_email']              = 'E-Mail';
$_['column_telephone']          = 'Telephone';
$_['column_customer_id']        = 'Customer ID';
$_['column_ip']                 = 'IP';
$_['column_user_agent']         = 'Browser';
$_['column_text']               = 'Text';
$_['column_consent_text_id']    = 'Text ID';

// Entry
$_['entry_status']              = 'Module enabled';
$_['entry_opencart']            = 'Connection to opencart.com';
$_['entry_consent_status']      = 'Ask for consent';
$_['entry_consent_information'] = 'Consent page';
$_['entry_policy_information']  = 'Personal data policy';
$_['entry_consent_form']        = 'Forms';
$_['entry_customer']            = 'Name, e-mail or telephone';
$_['entry_form']                = 'Form';
$_['entry_date_from']           = 'Date from';
$_['entry_date_to']             = 'Date to';

// Button
$_['button_export']             = 'Download CSV';

// Help
$_['help_status']               = 'A disabled extension blocks nothing and asks for no consent.';
$_['help_opencart']             = 'Marketplace, promotion blocks and the upgrade check. Each request tells opencart.com the store address and the OpenCart version.';
$_['help_consent_information']  = 'The consent text. The checkbox links to it, the page opens in a window.';
$_['help_policy_information']   = 'Optional. When set, the checkbox links to the policy too.';
$_['help_consent_form']         = 'If the checkbox cannot be added to a form (a theme with other markup), the form is accepted without it and a warning goes to the error log.';

// Error
$_['error_privacy_log'] = 'Could not load the consent log. Refresh the page and try again.';
$_['error_permission']          = 'Warning: You do not have permission to modify the privacy settings!';
$_['error_blocked']             = 'The connection to opencart.com is off in the privacy settings.';
$_['error_consent_information'] = 'Choose the consent page or turn the consent off.';
