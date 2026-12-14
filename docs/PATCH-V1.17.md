# UKreklamy v1.17 — Telegram reliability + UI fixes

## Changes
- Collapsed category descriptions use a two-line preview with ellipsis, expanded category shows full text, including categories without subservices.
- Extra categories (7+) can be shown and hidden repeatedly; hiding closes any expanded extra category.
- Portfolio navigation uses center snap coordinates for unequal widths, with clamping, keyboard support and repeated click targeting.
- Reverse portfolio cards clamp titles to two lines and summaries to three, reserve the footer CTA, keep existing Safari 3D transforms, tune the reversible flip easing to 640 ms, and preserve reduced-motion and keyboard focus styles.
- Telegram recognizes server-returned migrate_to_chat_id, stores old→new mapping, and retries the new chat without modifying wp-config.php.
- Telegram error codes are sanitized; 429 honors retry_after; transient errors have 5–60 minute backoff, permanent failures require manual retry, and concurrent deliveries of a lead use a DB advisory lock.
- Cron interval becomes 5 minutes, getMe health is checked approximately hourly, admin dashboard shows last delivery and oldest pending/failed lead.
- Fallback email goes to UKR_LEAD_ALERT_EMAIL if defined, otherwise WordPress admin_email. The email contains only a lead ID and protected admin link. wp_mail success is not a delivery receipt.

## Before deploy
1. Run syntax checks and the regression tests (see CI). Mock tests do not replace a real browser or WordPress integration test.
2. Backup database, production plugin/theme files and wp-config.php. Check production versions against the v1.16 branch: any separate mu-plugins or hotfixes may override frontend behavior.
3. Validate DB support for GET_LOCK / RELEASE_LOCK (same DB connection). Ensure the server supports and actually executes WP-Cron; use a system cron every five minutes where available. Confirm SMTP/notification address.
4. Do not copy staging DB, wp-config.php, secrets or uploads. Do not deploy the tests or .github directory.

## FTP deploy order (relative to /web)
Upload only these changed files, not entire WordPress folders:
1. wp-content/plugins/ukreklamy-core/class-ukr-telegram-reliability.php (new)
2. wp-content/plugins/ukreklamy-core/class-ukr-telegram-diagnostics.php
3. wp-content/plugins/ukreklamy-core/ukreklamy-core.php
4. wp-content/themes/ukreklamy/assets-v1153.css
5. wp-content/themes/ukreklamy/assets-v1153.js
6. wp-content/themes/ukreklamy/assets-v113.js
7. wp-content/themes/ukreklamy/template-parts/services.php
8. wp-content/themes/ukreklamy/assets-v116.css
9. wp-content/themes/ukreklamy/style.css

Prefer a maintenance window or an atomic file release. In step 2 the new diagnostics file references the new helper only at runtime; do not use the diagnostics between steps 2 and 3. Purge relevant Cloudflare HTML/asset cache after deployment. Do not overwrite or expose credentials.

## Acceptance
- Confirm test Telegram message and new site lead both arrive.
- Review old failed leads manually; check real vs test records and whether a contact already received a response. Retry real unsent leads individually. The migration response is needed for any old pending destination that has no saved mapping. If unavailable, do not blindly reroute: an administrator must verify the intended group and repair its stored pending ID.
- Verify no duplicate delivery when cron and manual retry overlap. Exact-once delivery is impossible if the remote service accepts a message but the HTTP response is lost.
- Verify fallback email reaches the intended recipient with no lead contact data. Confirm scheduled cron runs, not merely appears scheduled.
- Desktop + mobile: long descriptions (collapsed/expanded), 6 and 7+ categories, show/hide repeated, keyboard focus, carousel both directions and repeated clicks, final edge and touch swipe. Ensure previous case photo dialog and flip animation still work. Check short and very long titles/descriptions at narrow and wide card widths, visible ellipses, stable bottom CTA, fast repeated flip/unflip, keyboard focus, reduced motion and Safari rendering.
- Remove temporary ukr-telegram-debug.php from mu-plugins only after verifying delivery.

## Rollback
Restore prior theme and plugin files from backup (restore the core before removing the new helper), then deactivate/reactivate the old core plugin to restore its original hourly cron schedule if needed. Do not restore an outdated database over real lead data. Retain the corrected Chat ID. Check delivery afterward.

## Limitations
No production access or actual delivery from this branch. Existing host mail transport and cron execution require confirmation. Legacy mu-plugins on production were not in the repository branch. The current patch uses a bounded work batch, not a fully external job worker.
