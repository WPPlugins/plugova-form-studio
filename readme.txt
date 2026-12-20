=== Plugova Form Studio – Drag and Drop Contact Form Builder ===
Contributors: plugova
Tags: contact form, form builder, form entries, feedback form, survey
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Drag and drop contact form builder with saved entries, spam protection and phone fields with flags. Adds Stripe and PayPal payments to Contact Form 7.

== Description ==

Plugova Form Studio is a free drag and drop contact form builder for WordPress. Build a contact form, a feedback form, a customer survey or a quote request form in a few minutes, keep every form entry in your dashboard, and get an email notification each time someone sends one.

Already using Contact Form 7? Form Studio also saves its submissions, blocks its spam, adds Stripe and PayPal payments, and gives it a country list and phone field with flags, so you need no separate add-ons for those.

= Why Plugova Form Studio =

* **Every form entry is saved, in the free plugin.** Unlimited forms and unlimited entries, with search, read and unread, trash and "resend notification" on each entry. You never depend on an email arriving.
* **Spam protection that works on cached pages.** A hidden honeypot and a minimum fill time stop most bots without bothering visitors, and forms keep working behind page caches (LiteSpeed, WP Rocket, Cloudflare): when a cached page's security token has expired, the form gets a fresh one and sends again by itself. Add Google reCAPTCHA v2 or v3 for more.
* **A modern drag and drop form builder.** Drag fields in, see the form as visitors will, and change labels, placeholders, required fields and field sizes in place.
* **Test before you publish.** The builder's Test tab lets you fill in your form at computer, tablet and phone sizes, and shows what would happen: the entry, each email and what visitors see next. Nothing is saved, sent or charged.
* **Payments without an add-on.** Contact Form 7 forms can take Stripe or PayPal payments: a fixed amount or the price of the option a visitor picks. Visitors pay on Stripe's or PayPal's own secure page, and each entry shows whether it is paid.
* **Ready for international visitors.** A country list with flags and search, and phone numbers with a flag and dial code picker, saved in the full international format (+44 7911 123456).
* **No surprises.** No ads in your dashboard, no tracking, no account to create. Features of the optional Pro add-on are clearly marked.

= What you can build =

* Contact forms with name, email, phone and message fields.
* Quote request and enquiry forms.
* Feedback forms and customer satisfaction surveys, with multiple choice, checkboxes and dropdowns.
* Newsletter and waiting list sign-up forms with a GDPR consent checkbox.
* Support request, callback request and event registration forms.
* Booking, order and donation forms that take Stripe or PayPal payments (with Contact Form 7).
* International sign-up and delivery forms with a country list and phone numbers with flags.
* Any custom form, with hidden fields that record where visitors came from.

= Works with Contact Form 7 =

Already use Contact Form 7? Keep your forms. Contact Form 7 emails each message but does not keep a copy; with Form Studio active, every Contact Form 7 form gets a "Form Studio" tab in its editor that lets you:

* Save every submission in Form Studio → Entries, with search, read and unread, and trash, so a lost email no longer means a lost message.
* Block spam with a hidden honeypot and a time trap, invisible to visitors and fine on cached pages.
* Add a Google reCAPTCHA v2 checkbox above the submit button.
* Send visitors to a thank-you page after sending.
* Take payments with Stripe or PayPal: a fixed amount, or the price of the option a visitor picks. Visitors pay on Stripe's or PayPal's own secure page, and the entry shows when it is paid.
* Add a country drop-down with flags ([fs_country]) and a phone field with a flag and dial code picker ([fs_phone]), from two new buttons in the form editor.

No extra add-ons needed for saving submissions, spam protection, payments or country and phone fields.

Ready to switch? Form Studio → Tools → Copy forms from Contact Form 7 creates a Form Studio form with the same fields, notification emails and success message, ready for the drag and drop builder.

= Contact form and form builder features =

* 14 fields: single line text, paragraph, email (with confirmation), name, phone (optionally with country flags and dial codes), number, dropdown, multiple choice, checkboxes, country (with flags and search), consent (GDPR) checkbox, hidden, section heading and HTML block.
* Ready-made templates: contact form, feedback survey, support request, quote request, newsletter signup, callback request and blank.
* Email notifications to you and to the person who filled in the form, with smart tags such as {all_fields}, {field:3}, {form_title}, {user_email} and {query:utm_source} for campaign tracking.
* After sending: a thank-you message, another page, or any URL.
* Form block for the block editor, and the [formstudio id="123"] shortcode for classic pages, widgets and page builders.
* Import and export forms between sites, and copy forms from Contact Form 7.
* Translation ready; accessible markup with labels and error messages tied to their fields.

= Plugova Form Studio Pro =

The optional [Form Studio Pro](https://plugova.com/product/form-studio-pro/) add-on adds conditional logic, multi-step forms, quiz and evaluation scoring, file uploads, Stripe card payments inside Form Studio forms, address, date, website and rating fields, CSV export of entries, entry notes and more templates. The free plugin is complete on its own and never stops working.

== Installation ==

1. In WordPress go to Plugins → Add New, search for "Plugova Form Studio", then click Install and Activate.
2. Go to Form Studio → Add New, pick a template and drag in the fields you need. Click Save.
3. Add the form to a page with the "Form Studio form" block, or paste its shortcode, e.g. [formstudio id="123"].

== Frequently Asked Questions ==

= Is Plugova Form Studio free? =

Yes. There is no limit on the number of forms or entries, and nothing in the free plugin stops working. The optional Pro add-on adds advanced features on top.

= Are form entries saved? =

Yes. Every entry is stored in your WordPress database and listed under Form Studio → Entries, in addition to the email notification.

= Can I make a survey or feedback form? =

Yes. Start from the Feedback survey template, or add multiple choice, checkbox and dropdown fields to any form. Every answer is saved as an entry you can read in your dashboard.

= Does it work with page builders? =

Yes. Paste the [formstudio id="123"] shortcode into any page builder, widget or theme area that accepts shortcodes, or use the "Form Studio form" block in the block editor.

= Can I add a GDPR consent checkbox? =

Yes. Add the Consent / Agreement field to any form and write your own agreement text. Entries stay on your own site, and you can delete them at any time.

= Does it work with page caching? =

Yes. Every submission is checked with a WordPress nonce; when a page served from a cache holds one that has expired, the form gets a fresh one and sends again by itself.

= How do I stop spam? =

The honeypot and minimum fill time are on by default. For more protection add your Google reCAPTCHA keys under Form Studio → Settings → Spam protection and choose reCAPTCHA in the form's settings.

= Does the plugin send data anywhere? =

Only if you turn on reCAPTCHA; see External services below. Otherwise everything stays on your site.

= How do I add a form to a page? =

Use the "Form Studio form" block, or copy the shortcode from Form Studio → All Forms. You can also click Embed → Create page in the form builder to get a draft page with the form on it.

= Does it work with Contact Form 7? =

Yes. With Contact Form 7 active, each of its forms gets a "Form Studio" tab in the Contact Form 7 editor. Submissions are saved in Form Studio → Entries and a honeypot and time trap block spam, both on by default; you can also add a reCAPTCHA v2 checkbox and a page to redirect to after sending. Fields that Contact Form 7 marks do-not-store are never saved. Forms with `do_not_store: true` are not saved either, unless they take a payment: a payment needs its entry.

= Can Contact Form 7 forms take payments? =

Yes. Add your Stripe and/or PayPal keys under Form Studio → Settings → Payments, then switch on "Take a payment" in the Form Studio tab of a Contact Form 7 form. Set a fixed amount, or let the price come from a field such as [select plan "Basic|19" "Pro|49"] (visitors see the name, the number after | is charged). After sending, visitors go to Stripe's or PayPal's secure payment page; when they come back, the payment is confirmed with Stripe or PayPal and the entry is marked paid. Card details never reach your site.

= How do I add a phone field with country flags? =

In Form Studio, add a Phone field and choose the format "International, with country flags and dial codes", or add the Country field for a country list with flags. In Contact Form 7, use the new "phone (flags)" and "country (flags)" buttons, which add [fs_phone] and [fs_country]. Phone numbers are saved with their dial code, e.g. +44 7911 123456.

= Can I move my Contact Form 7 forms to Form Studio? =

Yes. Go to Form Studio → Tools → Copy forms from Contact Form 7. Each copy gets the same fields, notification emails (mail-tags such as [your-name] become smart tags) and success message; CAPTCHA and quiz fields are left out. Your Contact Form 7 forms are not changed.

= Can I remove all data when I uninstall? =

Yes. Turn on "Delete all data when the plugin is deleted" under Form Studio → Settings before deleting the plugin.

== External services ==

The plugin can use Google reCAPTCHA against spam, and Stripe and PayPal for payments. None of them is used until you add its keys in Form Studio → Settings and switch it on for a form. Flags and country data come with the plugin; nothing is loaded from other sites for them.

= Google reCAPTCHA =

Checks that a form is filled in by a person. On pages showing a form that uses reCAPTCHA, the visitor's browser loads https://www.google.com/recaptcha/api.js, which Google uses to assess the visit. When the form is sent, your site sends Google the reCAPTCHA response token, your secret key and the visitor's IP address (to https://www.google.com/recaptcha/api/siteverify) to verify it.
Google [Terms of Service](https://policies.google.com/terms) and [Privacy Policy](https://policies.google.com/privacy).

= Stripe =

Takes card payments for Contact Form 7 forms where you switched payments on. After such a form is sent, your site sends Stripe (https://api.stripe.com) the amount, currency, the description of what is paid for, the visitor's email address and the links back to your site, and sends the visitor to Stripe's payment page (checkout.stripe.com). When the visitor returns, your site asks Stripe whether the payment succeeded. Card details are entered on Stripe's page only. Stripe also checks your keys when you save the Payments settings.
Stripe [Services Agreement](https://stripe.com/legal/ssa) and [Privacy Policy](https://stripe.com/privacy).

= PayPal =

Takes PayPal payments for Contact Form 7 forms where you switched payments on. After such a form is sent, your site sends PayPal (https://api-m.paypal.com, or api-m.sandbox.paypal.com in sandbox mode) the amount, currency, the description of what is paid for, the visitor's email address and the links back to your site, and sends the visitor to PayPal's payment page (paypal.com). When the visitor returns, your site asks PayPal to complete (capture) the payment. PayPal also checks your client ID and secret when you save the Payments settings.
PayPal [User Agreement](https://www.paypal.com/legalhub/paypal/useragreement-full) and [Privacy Statement](https://www.paypal.com/legalhub/paypal/privacy-full).

== Credits ==

Country flags, the country list and the phone number picker use [intl-tel-input](https://github.com/jackocnr/intl-tel-input) by Jack O'Connor (MIT license), bundled unminified in assets/vendor/intl-tel-input.

== Developer hooks ==

Actions

* formstudio_loaded( $plugin )
* formstudio_register_fields( $registry ) – `$registry->add( new My_Field() )`, My_Field extends FStudio_Field.
* formstudio_after_submission( $entry_id, $form, $values, $ctx )
* formstudio_payment_completed( $entry_id, $payment, $form, $ctx )
* formstudio_delete_entry( $entry, $form )
* formstudio_enqueue_form( $form ), formstudio_builder_enqueue( $form )
* formstudio_admin_menu( $cap ), formstudio_admin_notices_print()
* formstudio_entry_main_after( $entry, $form ), formstudio_entry_side_after( $entry, $form )
* formstudio_cf7_entry_saved( $entry_id, $contact_form, $submission ) – a Contact Form 7 submission was saved as an entry.
* formstudio_checkout_completed( $entry_id, $payment ) – a Stripe Checkout or PayPal payment was confirmed.

Filters

* formstudio_capability, formstudio_is_pro, formstudio_upgrade_url
* formstudio_form_before_render, formstudio_form_pages, formstudio_pages_header, formstudio_js_config, formstudio_hidden_inputs, formstudio_field_attributes
* formstudio_visibility( $visible, $form, $values ) – which fields are shown (conditional logic).
* formstudio_validate_field, formstudio_validation, formstudio_spam_check
* formstudio_process_payment( null, $form, $ctx, $posted ) – return null or a payment result.
* formstudio_entry_values, formstudio_notification, formstudio_notification_attachments, formstudio_confirmation, formstudio_email_html
* formstudio_smart_tags, formstudio_smart_tag_value
* formstudio_sanitize_field, formstudio_sanitize_settings, formstudio_default_form_settings
* formstudio_settings_schema, formstudio_settings_defaults, formstudio_settings_saved
* formstudio_templates, formstudio_builder_data, formstudio_builder_settings_schema
* formstudio_entries_columns, formstudio_entries_column, formstudio_entries_views, formstudio_entries_bulk_actions, formstudio_entry_action, formstudio_entry_buttons, formstudio_entries_page_actions, formstudio_transaction_url
* formstudio_client_ip
* formstudio_entries_form( null, $id ), formstudio_entries_form_groups – show another plugin's forms in the Entries screens; read them with `FStudio_Form_Store::get_for_entries( $id )`.

JavaScript

* Builder: `window.FormStudioBuilder.addFilter / addAction` (preview, optionSections, settingsSections, settingsSection, notificationSchema, notificationCard, confirmationCard, multipleConfirmations, fieldDeleted).
* Front end: `window.FormStudio.on( name, fn )` (init, change, check, focus, beforeSend, response, needsAjax). Forms fire a bubbling `formstudio:submitted` event; `window.formstudioInit()` sets up forms added later.

== Screenshots ==

1. The drag and drop form builder: add fields from the left, arrange them on the form, and edit each one in Field options.
2. The contact form on a page (Twenty Twenty-Five theme).
3. Every entry is saved in your dashboard, with unread entries marked, search and bulk actions.
4. One entry with all its answers, the page it came from, and buttons to mark it read, resend the emails or trash it.
5. All your forms with their shortcodes and entry counts.
6. Start from a blank form or a ready-made template.
7. Spam protection: a honeypot and time trap on every form, plus optional Google reCAPTCHA v2 or v3.

== Changelog ==

= 1.3.0 =
* New: a Test tab in the form builder. Fill in your form as a visitor would, with your unsaved changes, at computer, tablet or phone size, and see what would happen: the entry, each email with its recipients and subject, any payment, and the next step. Nothing is saved, sent or charged.
* New: Create page in the Embed dialog makes a draft page with your form on it.
* New: four templates: support request, quote request, newsletter signup and callback request.
* New: an empty form's Entries screen explains what happens next, with buttons to try the form and to add it to a page.
* Improved: drop-down lists in the admin, the builder and your forms open in the plugin's own style (in Chrome and Edge; other browsers keep their usual list).
* Improved: field previews in the builder look like the real form, and dates in the Forms list stay on one line.
* Security: only people who can manage Form Studio can create or change forms. Before, Editors and Authors could change them through WordPress's XML-RPC interface.
* Security: Contact Form 7 payments only charge the prices set in a drop-down, radio button, checkbox or number field. A price taken from a hidden or text field could be changed by visitors.
* Security: the builder's preview of HTML blocks keeps only web, email and phone links.
* Fixed: signed-in visitors paying through Contact Form 7 now see "Payment received" when they come back.
* Fixed: PayPal payments are captured only once the payer has approved them, and each payment is recorded once, with one email.
* Fixed: visitors no longer see the payment provider's error text; it stays in the entry's notes.
* Fixed: the form preview showed the home page on sites that redirect their home page.
* Fixed: Russian and Kazakh phone numbers typed without the leading 8 keep all their digits.
* Fixed: the page address saved with entries on sites in a sub-folder, redirects that start with {site_url}, a failed form save that still said "Saved", and Forms search, which now looks at titles only.
* Fixed: clicking a menu item, a settings tab or a button in Form Studio's admin no longer leaves a blue border around it. Keyboard users still see a focus ring.
* Uninstall with "Delete all data" also removes Form Studio's temporary data, and on a network cleans every site that turned it on.

= 1.2.0 =
* New: Stripe and PayPal payments for Contact Form 7 forms. A fixed amount or the price from a field, payment on Stripe's or PayPal's secure page, entries marked paid once the provider confirms it, an hourly check for visitors who close the tab, and a "Check payment" button on the entry.
* New: Payments settings tab with Stripe and PayPal keys, test/sandbox and live modes and a connection check.
* New: Country field with flags and search, and a phone format with country flags and dial codes (numbers are saved as +44 7911 123456).
* New: [fs_country] and [fs_phone] form-tags for Contact Form 7, with buttons in its form editor.
* Improved: the Forms list has compact rows, field counts, unread entries and always-visible actions.
* Improved: settings switches line up on the right, and keep their look when other plugins style checkboxes.
* Form Studio Pro users: update Pro to 1.1.2 so its Stripe card field settings appear in the new Payments tab.

= 1.1.0 =
* New: Contact Form 7 support. Each Contact Form 7 form gets a "Form Studio" tab in its editor: save submissions in Form Studio → Entries, block spam with a honeypot and time trap, add a reCAPTCHA v2 checkbox, and redirect after sending.
* New: Tools → Copy forms from Contact Form 7, with their fields, notification emails and success message.
* The Entries screen lists Contact Form 7 forms in their own group. Form Studio Pro 1.1.1 exports their entries to CSV.
* Developers: `FStudio_Form_Store::get_for_entries()`, the `formstudio_entries_form` and `formstudio_entries_form_groups` filters and the `formstudio_cf7_entry_saved` action.

= 1.0.1 =
* Fix: the Small and Medium field sizes now apply on the front end to single line text, email, phone and number fields, as they already did in the builder. Name, email confirmation and address fields still fill their columns.
* Readme: clearer description, new FAQ entries and tags.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.3.0 =
Security fixes: Editors could change forms through XML-RPC, and some Contact Form 7 payment setups let visitors change the price. Also adds a Test tab in the builder and four templates. Update recommended.

= 1.2.0 =
Adds Stripe and PayPal payments for Contact Form 7 forms, a Country field and phone fields with flags. Using Form Studio Pro? Update it to 1.1.2 as well.

= 1.1.0 =
Adds Contact Form 7 support. If Contact Form 7 is active, its submissions are now saved in Form Studio → Entries and its forms get a hidden honeypot. Switch either off per form in the Form Studio tab of Contact Form 7's editor.

= 1.0.1 =
Field sizes now work on the front end: text, email, phone and number fields left on the default Medium size are up to 480px wide, as in the builder. Choose Large for full width.
