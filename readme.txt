=== LW fast login ===
Contributors: lovewoo
Tags: social login, google login, facebook login, woocommerce, turnstile
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let customers sign in faster with Facebook or Google! Includes human verification. Works on WordPress sites and WooCommerce stores.

== Description ==

Make sign-in faster and easier for customers. Add Facebook and Google sign-in to WordPress and WooCommerce.

LINE sign-in and optional Meta pixel integration require the standalone Pro edition.

Works on standalone WordPress sites and WooCommerce stores. Customers can continue to sign in with their email and password.

= Choose where social sign-in appears =

Show buttons on WordPress login and registration pages, WooCommerce My Account or above the Checkout block. On classic checkout, choose the expandable login form or a separate notice.

Choose a classic WordPress menu to append square sign-in buttons on screens up to 1024px wide. With Woostify and WooCommerce, you can keep the original sidebar account position instead.

Use `[lw_fast_login view="icons"]` anywhere shortcodes are supported. These icons use the same outline or solid style at any screen width. Only signed-out visitors see verified, enabled providers.

= Customize your login buttons =

Edit button labels and choose rounded outlines or a solid style. Use `[lw_fast_login]` for the full login area or `[lw_fast_login view="social"]` for social buttons only.

= Connect an existing account =

Members can connect or disconnect a provider. When a social email matches an existing membership, the first connection requires verification.

= Human verification =

Enable Cloudflare Turnstile to protect email sign-in and registration. Test your saved keys and see the result immediately in settings.

= Login statistics =

Compare currently linked members with successful sign-ins over the last 30 days. Each member counts once per provider, even if they sign in several times. Linking alone does not count as a sign-in.

= Find members by sign-in method =

See connected providers and the last recorded login method in Users and WooCommerce Memberships. Filter by either column or both. Earlier login methods are not reconstructed.

= Setup diagnostics =

Check HTTPS, PHP OpenSSL, provider status, callback URLs, and the latest Turnstile test result. See when counting failed or resumed. Missed sign-ins are not added retroactively.

= LINE sign-in｜🔒 Pro =

The standalone Pro edition lets customers sign in with LINE. The free plugin contains no LINE sign-in module.

= Meta pixel integration｜🔒 Pro =

With valid consent and a verified Facebook login, Pro can attach the Facebook Login ID to eligible events from SweetCode Pixel Manager Pro or PixelYourSite Free. Purchase matching is optional and requires consent covering purchases. Only the Pixel Manager integration supports matching on a later payment notification. The free edition includes neither integration.

Facebook and Google sign-in require HTTPS, PHP OpenSSL and administrator-supplied credentials. Each provider must pass its test sign-in before its buttons appear. Administrators and other privileged accounts use their regular sign-in flow.

== Installation ==

1. Activate LW fast login.
2. Open Settings > LW fast login, or WooCommerce > Settings > LW fast login when WooCommerce is active.
3. Configure Facebook and/or Google. Copy the exact callback URL shown into the provider's developer console.
4. Save the ID and secret, run the provider's test sign-in, enable it and save.
5. Select the button locations. For classic checkout's expandable form, enable WooCommerce's checkout login reminder first.
6. To enable Turnstile, save a Site Key and Secret Key, complete the key test, then enable protection. These keys are available from Cloudflare even when your DNS is hosted elsewhere.

== Frequently Asked Questions ==

= Can I use this without WooCommerce? =
Yes. Enable the native WordPress login location or use the shortcode. For social registration, the site must allow WordPress registrations. New social registrations on WordPress multisite are unavailable.

= Will existing members get a second account? =
A first social login with the email of an existing account requires mailbox verification before linking. Members can also sign in normally and link a provider from their account. Subsequent sign-ins use the saved binding. The plugin does not import bindings from other social login plugins.

= Can I use a page builder? =
Use the shortcode in an area that renders WordPress shortcodes, outside any existing login form. For automatic placement the theme or builder must keep the corresponding WooCommerce hooks. Try your specific template with a test account.

= Does this change checkout payments or place orders? =
The checkout placement provides a sign-in entry, then returns the member to the checkout page. WooCommerce still handles order placement and payment.

= What does Turnstile protect? =
It validates WordPress and WooCommerce email sign-in and registration when enabled. Password reset, comments, checkout guest fields and arbitrary third-party forms are outside its scope. If Simple CAPTCHA with Cloudflare Turnstile already protects a form, its verification takes precedence for that form.

= What happens to data when the plugin is removed? =
Deactivation retains settings, bindings and counts. Removing the last installed edition through WordPress removes its settings, identity bindings, login methods and counts. WordPress and WooCommerce accounts and orders remain.

== Screenshots ==

1. Facebook and Google sign-in, with the LINE option labeled Pro.
2. Cloudflare Turnstile on the email sign-in form.
3. Linked members, successful sign-ins in the last 30 days and setup diagnostics.
4. Choose a mobile menu or use the icon shortcode with outline or solid square buttons.
5. Filter users by connected accounts and last login method. Also works with WooCommerce Memberships.

== External Services ==

Facebook, Google and Cloudflare are optional integrations. Login sends data to the selected provider after the visitor chooses it. Administrators use their own provider accounts and register their own callback URLs.

* Facebook Login uses https://www.facebook.com/ and https://graph.facebook.com/. It sends the app ID, callback and state to start authorization. The server exchanges the authorization code using the app secret, verifies the token against the app, and reads an account ID and optional name/email. [Platform Terms](https://developers.facebook.com/terms/) and [Privacy Policy](https://www.facebook.com/privacy/policy/).
* Google OAuth uses https://accounts.google.com/, https://oauth2.googleapis.com/ and https://www.googleapis.com/oauth2/v3/certs. It sends the client ID, callback, scopes, state, nonce and PKCE challenge. The server exchanges the authorization code using the configured client secret and PKCE verifier, then validates the signed identity and optional profile/email. Public verification keys are cached for up to one hour. [API Terms](https://developers.google.com/terms/) and [Privacy Policy](https://policies.google.com/privacy).
* Cloudflare Turnstile loads https://challenges.cloudflare.com/turnstile/v0/api.js on protected forms or when an administrator opens the configured key test. The browser interacts with Cloudflare during verification. The server uses the configured private key and the submitted token to verify the challenge at https://challenges.cloudflare.com/turnstile/v0/siteverify. [Terms](https://www.cloudflare.com/website-terms/) and [Turnstile Privacy Addendum](https://developers.cloudflare.com/turnstile/reference/turnstile-privacy-addendum/).

== Privacy ==

Provider credentials and temporary flow data are encrypted at rest with a key derived from WordPress salts. A short-lived first-party cookie binds the flow to the browser. The plugin stores the social account identifier, app scope, WordPress user ID and linking timestamp. Access and refresh tokens are not retained. A short-lived, salted key derived from the visitor's IP is used locally for rate limiting. Verification messages are delivered by your site's configured email service.

Each site stores the last recorded login method per account. Linked member counts use current connections. The sign-in count uses local daily totals. It does not include member IDs, email addresses or IP addresses. Older daily aggregates are removed by WordPress scheduled cleanup. The plugin integrates with WordPress personal data export and erasure.

== Changelog ==

= 1.0.8 =
* Include Traditional Chinese for the login forms and settings. WordPress language packs take priority when available.

= 1.0.7 =
* Verify the matching WooCommerce form before restoring sign-in and registration fields.
* Update member list query placeholders and prefix local variables.

= 1.0.6 =
* Add a choice of classic WordPress menu for mobile sign-in and the [lw_fast_login view="icons"] shortcode. Keep the original Woostify sidebar option.
* Show linked members, last sign-in method and filters in Users and WooCommerce Memberships.
* Compare linked members with 30-day sign-ins and flag counting issues in setup diagnostics.
* Distinguish a cancelled Facebook sign-in from other authorization errors.

= 1.0.5 =
* Improve the settings layout and display the LoveWoo plugin catalog below the settings.
* Show the LINE add-on status within the social login settings.

= 1.0.4 =
* Sanitize nonce inputs before verification.
* Initialize login tables for existing and new sites on WordPress multisite.
* Use WordPress.org language packs for plugin translations.

= 1.0.3 =
* Update the directory description, localized plugin list text, and screenshot captions.

= 1.0.2 =
* Prepare database table names in login statistics queries.
* Validate login request methods, rate-limit IP addresses, and submitted settings.

= 1.0.1 =
* Update the Human Verification checkmark and status immediately after a Turnstile key test.
* Improve the mobile menu style preview and narrow the login statistics and setup diagnostics panels.

= 1.0.0 =
* First WordPress.org edition with Facebook and Google login, 30-day login statistics and setup diagnostics.
* Includes optional Cloudflare Turnstile, WooCommerce login placement and a Traditional Chinese translation.
