# Changelog

All notable changes to this project are documented in this file, in the [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) format. The project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Fixed
- The hpmodel module (product variants) rewrote the address bar on load and dropped `?oppref=` before the pixel could read it. The current query string is now kept.

## [1.0.0-beta.1] - 2026-11-30

### Added
- OpenAI Measurement Pixel on every page, added as an OpenCart Analytics extension.
- Events: `contents_viewed`, `items_added`, `checkout_started` and `order_created`, with server-side prices in the visitor's currency.
- Hashed customer data (email, phone, customer ID, name) and plain-text location data.
- Cookie consent mode.
- Optional Conversions API `order_created` from the server, deduplicated with the pixel and carrying the stored ad click (`oppref`).
- OCMOD operation that keeps `oppref` in SEO Pro redirects.
