# ChatGPT Ads Pixel for OpenCart 3

> **Beta.** This version has not been tested on a live store yet. Try it on a staging copy first and report problems in [Issues](../../issues).

An OpenCart 3.0.x extension for [ChatGPT Ads conversion tracking](https://developers.openai.com/ads/measurement-pixel). It adds the OpenAI Measurement Pixel, sends ecommerce events with real prices, adds hashed customer data, and can send orders from the server through the [Conversions API](https://developers.openai.com/ads/conversions-api). No theme edits are needed.

Companion extension: [ChatGPT Ads Product Feed](https://github.com/VolodymyrShmaiser/opencart-chatgpt-ads-feed).

[Русская версия](README.ru.md)

## Features

- **Pixel on every page**, added as an OpenCart *Analytics* extension. No theme changes.
- **Events**, with prices taken from OpenCart data (not parsed from the page), in the visitor's currency, with tax following your store settings:
  - `contents_viewed`: product page
  - `items_added`: add to cart, on any page that uses OpenCart's standard AJAX cart
  - `checkout_started`: checkout page
  - `order_created`: order success page, with `event_id = order_<ID>` for deduplication
- **Hashed customer data.** Email, phone, customer ID, first and last name are normalized and SHA-256 hashed as the spec requires. Country, city and postcode are sent in plain text. This data is sent on the order page and for logged-in customers on every page.
- **Phone normalization** with a configurable calling code. For example, with code 380 the number `0671234567` becomes `380671234567`.
- **Cookie consent mode.** The pixel starts with tracking off and your cookie banner calls `oaiq("consent", true)`.
- **Conversions API (optional).** A confirmed order is sent from the server when it gets a processing or complete status (System → Settings → Option). In consent mode only orders of visitors who agreed are sent. The ad click (`__oppref`), `__obref`, IP and user agent of the buyer's browser are stored with the order and sent too. The order uses the same ID as the pixel event, so it is counted once.
- **Keeps the ChatGPT click ID (`?oppref=`) on any store setup.** Two universal safeguards, not tied to specific extensions:
  - **Server redirects** (SEO URL extensions such as SEO Pro, language and HTTPS redirects) all go through OpenCart's `Response::redirect()`. An OCMOD patch adds `oppref` back if the target URL lost it, and stops if that would cause an endless redirect. SEO Pro is also patched to accept `oppref`.
  - **Address rewrites in the browser.** Some themes and modules (variant switchers, filters) call `history.replaceState`/`pushState` before the async pixel loads. A small inline script in `<head>` keeps `oppref` in the rewritten address.

## Requirements

- OpenCart 3.0.x (3.0.0.0 – 3.0.4.x)
- PHP 7.0+ with cURL
- A Pixel ID from ChatGPT Ads Manager → Conversions
- For server events: a Conversions API key (Ads Manager → Conversions → key icon)

## Installation

1. Download `oaiq_chatgpt_pixel.ocmod.zip` from [Releases](../../releases), or build it with `python build.py`.
2. Go to **Extensions → Installer** and upload the zip.
3. Go to **Extensions → Modifications** and click **Refresh**. This applies the SEO Pro fix.
4. Go to **Extensions → Extensions**, choose the type **Analytics**, find **ChatGPT Ads Pixel**, click **Install**, then **Edit**.
5. Enter the Pixel ID, set Status to Enabled, then save.
6. **If you pasted the pixel code into your theme by hand, remove it.** Otherwise the pixel loads twice.
7. Optional: enable the Conversions API and paste the key.

Check the result in Ads Manager → Conversions → Event stream. Browser events show as `pixel_sdk`, server events as `server_to_server`.

To update, upload the new zip, refresh modifications and click **Save** once on the extension page.

## Privacy

Personal data never leaves the store in plain text. Email, phone, name and customer ID are hashed before they are sent. Enable **Wait for cookie consent** if your visitors must opt in, for example under GDPR.

## Author and services

Made by [Site-Promo](https://site-promo.com/), a web studio. We build and maintain online stores on OpenCart and other platforms, set up ChatGPT Ads, Google Ads and analytics, and do custom extension development.

Need a website built, maintained or improved? Contact us at **[site-promo.com](https://site-promo.com/)**.

## License

[GPL-3.0](LICENSE)
