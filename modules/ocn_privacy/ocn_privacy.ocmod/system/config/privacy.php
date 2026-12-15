<?php
// Shared event codes keep the bundled and standalone installations mutually exclusive.

// Forms that ask for consent to the processing of personal data (152-FZ).
// view: template the checkbox is added to, form: id of the form in it,
// submit: controller the form posts to, fields: post fields kept in the consent log.
// The checkbox goes in front of the last anchor (by default <div class="text-end">) before
// the submit button of the form, or right before the button if there is no anchor.
$_['ocn_privacy_consent_forms'] = [
	'register' => [
		'view'   => 'account/register',
		'form'   => 'form-register',
		'submit' => 'account/register.register',
		'fields' => ['name' => ['firstname', 'lastname'], 'email' => ['email'], 'telephone' => ['telephone']]
	],
	'checkout' => [
		'view'   => 'checkout/register',
		'form'   => 'form-register',
		'submit' => 'checkout/register.save',
		'fields' => ['name' => ['firstname', 'lastname'], 'email' => ['email'], 'telephone' => ['telephone']]
	],
	'contact'  => [
		'view'   => 'information/contact',
		'form'   => 'form-contact',
		'submit' => 'information/contact.send',
		'fields' => ['name' => ['name'], 'email' => ['email'], 'telephone' => []]
	],
	'review'   => [
		'view'   => 'product/review',
		'form'   => 'form-review',
		'submit' => 'product/review.write',
		'fields' => ['name' => ['author'], 'email' => [], 'telephone' => []]
	],
	'return'   => [
		'view'   => 'account/returns_form',
		'form'   => 'form-return',
		'anchor' => '<div class="row">',
		'submit' => 'account/returns.save',
		'fields' => ['name' => ['firstname', 'lastname'], 'email' => ['email'], 'telephone' => ['telephone']]
	]
];

$_['ocn_privacy_events'] = [
	[
		'code'        => 'ocn_privacy_marketplace',
		'description' => 'Replaces the opencart.com marketplace with a notice while the connection to opencart.com is off.',
		'trigger'     => 'admin/controller/marketplace/marketplace*/before',
		'action'      => 'extension/ocn_privacy/privacy/privacy.block',
		'status'      => 1,
		'sort_order'  => 0
	],
	[
		'code'        => 'ocn_privacy_promotion',
		'description' => 'Skips the opencart.com promotion block in the extension lists while the connection to opencart.com is off.',
		'trigger'     => 'admin/controller/marketplace/promotion/before',
		'action'      => 'extension/ocn_privacy/privacy/privacy.promotion',
		'status'      => 1,
		'sort_order'  => 0
	],
	[
		'code'        => 'ocn_privacy_upgrade',
		'description' => 'Replaces the upgrade check against opencart.com with a notice while the connection to opencart.com is off.',
		'trigger'     => 'admin/controller/tool/upgrade*/before',
		'action'      => 'extension/ocn_privacy/privacy/privacy.block',
		'status'      => 1,
		'sort_order'  => 0
	],
	[
		'code'        => 'ocn_privacy_counters_dashboard',
		'description' => 'Warns on the dashboard about foreign counters on the storefront: their cross-border transfer needs a notice to Roskomnadzor.',
		'trigger'     => 'admin/view/common/dashboard/after',
		'action'      => 'extension/ocn_privacy/privacy/privacy.dashboard',
		'status'      => 1,
		'sort_order'  => 0
	],
	[
		'code'        => 'ocn_privacy_counters_analytics',
		'description' => 'Warns in the list of analytics extensions about foreign counters on the storefront.',
		'trigger'     => 'admin/view/extension/analytics/after',
		'action'      => 'extension/ocn_privacy/privacy/privacy.analytics',
		'status'      => 1,
		'sort_order'  => 0
	],
	[
		'code'        => 'ocn_privacy_cookie',
		'description' => 'Cookie banner text: what is stored and that analytics waits for the consent, with Accept all and Necessary only buttons.',
		'trigger'     => 'catalog/view/common/cookie/before',
		'action'      => 'extension/ocn_privacy/other/cookie.banner',
		'status'      => 1,
		'sort_order'  => 0
	]
];

foreach ($_['ocn_privacy_consent_forms'] as $code => $form) {
	$_['ocn_privacy_events'][] = [
		'code'        => 'ocn_privacy_consent_' . $code . '_view',
		'description' => 'Adds the consent to the processing of personal data checkbox to the ' . $code . ' form.',
		'trigger'     => 'catalog/view/' . $form['view'] . '/after',
		'action'      => 'extension/ocn_privacy/other/consent.form',
		'status'      => 1,
		'sort_order'  => 0
	];

	$_['ocn_privacy_events'][] = [
		'code'        => 'ocn_privacy_consent_' . $code . '_check',
		'description' => 'Refuses the ' . $code . ' form without the consent to the processing of personal data.',
		'trigger'     => 'catalog/controller/' . $form['submit'] . '/before',
		'action'      => 'extension/ocn_privacy/other/consent.check',
		'status'      => 1,
		'sort_order'  => 0
	];

	$_['ocn_privacy_events'][] = [
		'code'        => 'ocn_privacy_consent_' . $code . '_log',
		'description' => 'Writes the consent given in the ' . $code . ' form to the consent log.',
		'trigger'     => 'catalog/controller/' . $form['submit'] . '/after',
		'action'      => 'extension/ocn_privacy/other/consent.log',
		'status'      => 1,
		'sort_order'  => 0
	];
}

unset($code, $form);

// The merchant selects their own pages and explicitly enables consent.
$_['ocn_privacy_settings'] = [
	'other_privacy_status'                 => '0',
	'other_privacy_opencart'               => '1',
	'other_privacy_consent_status'         => '0',
	'other_privacy_consent_information_id' => '0',
	'other_privacy_policy_information_id'  => '0',
	'other_privacy_consent_form'           => ['register', 'checkout', 'contact', 'review', 'return']
];
