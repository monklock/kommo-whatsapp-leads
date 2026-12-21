=== Kommo WhatsApp Conversions ===
Contributors: monklock
Tags: kommo, whatsapp, conversions, ga4, woocommerce
Requires at least: 6.0
Requires PHP: 8.0
Stable tag: 1.1.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Records confirmed incoming WhatsApp leads from Kommo and sends privacy-safe GA4 events.

== Description ==

The plugin creates `kommo_whatsapp_lead` only after an incoming Kommo text message contains an active `KWC-XXXXXXXX` intent token. Opening `/go-whatsapp` or WhatsApp is not a conversion.

It reads existing gclid, gbraid and wbraid cookies, captures GA4 client/session IDs, prevents duplicate conversions, hashes sender IDs, and sends GA4 in the background. Message text, customer phone numbers, raw payloads, contact IDs and secrets are not stored.

== Installation ==

1. Upload the `kommo-whatsapp-leads` directory and activate the plugin.
2. Create a published WordPress page with slug `go-whatsapp`.
3. Define `KWC_PHONE_NUMBER`, `KWC_KOMMO_WEBHOOK_SECRET`, `KWC_GA4_MEASUREMENT_ID`, and `KWC_GA4_API_SECRET` in `wp-config.php`.
4. Optionally define `KWC_ALLOWED_ORIGINS` and `KWC_DEBUG`.
5. Configure the Kommo Incoming message received webhook as `/wp-json/kommo-whatsapp-conversions/v1/webhook/VERY_LONG_SECRET`.
6. Keep the existing GTM tag that stores advertising cookies for 90 days.

== Frequently Asked Questions ==

= Does opening WhatsApp count as a lead? =

No. A valid incoming text-message webhook containing an active token is required.

= Which Kommo origin should I allow? =

The value is provider-specific. Observe the first real webhook with safe debug enabled, verify `add[]`, add the origin to `KWC_ALLOWED_ORIGINS`, and disable debug.

= Is Google Ads API used? =

No. Mark `kommo_whatsapp_lead` as a GA4 key event and import it into Google Ads.

== Privacy ==

The plugin does not store message text, phone numbers, raw webhook payloads, or Kommo contact IDs. Sender uniqueness uses a keyed HMAC hash. GA4 receives no tokens, advertising IDs, sender hashes, provider message IDs, origins, or full URLs.

== Limitations ==

The first release does not support WhatsApp calls, Kommo OAuth, Meta webhooks, Google Ads API, or automatic retries for failed GA4 deliveries. Converted records remain in the database after deactivation and uninstall.

== Changelog ==

= 1.1.3 =
* Add interactive metric explanations, the conversion formula, GA4 delivery breakdown and lead quality definitions.

= 1.1.2 =
* Use English throughout the administrative dashboard, lead details, confirmations and notices.

= 1.1.1 =
* Verify the installed database schema before reporting and recover incomplete additive upgrades.
* Recover available counters independently and display a diagnostic when statistics queries fail.
* Capture device, browser and OS from each click request independently of marketing cookie consent, without retaining the full User-Agent.
* Record capture context for new intents and show reasons for missing fields in the lead details.

= 1.1.0 =
* Search historical intents by attention code, filter and paginate all clicks, and export the complete filtered report as CSV.
* Display report dates in Buenos Aires time and classify confirmed conversations locally.
* Capture available first and last campaign attribution and device details for new intents using an additive database migration.

= 1.0.0 =
* Initial release.
