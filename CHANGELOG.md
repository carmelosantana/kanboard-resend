# Changelog

## 1.1.1 — 2026-12-11

- Removed a PHP 8.5 deprecation (`curl_close`).

## 1.1.0 — 2026-11-29

- **Settings → Resend** uses Harbor 2.3.0's admin settings layout: setting rows with descriptions, a save bar, and the API key as a secret field that never echoes the stored value. Without Harbor the page keeps core styles.
- Recommends Harbor 2.3.0.

## 1.0.0 — 2026-11-18

- `resend` mail transport: sends every Kanboard email through the Resend HTTP API.
- Admin-only **Settings → Resend** page: API key (stored, masked, never echoed), optional from address and from name, active-transport status.
- `RESEND_API_KEY` fallback and `RESEND_API_URL` override.
