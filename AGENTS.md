# Aquarius WordPress

This repository is the source of truth for the WordPress theme and plugins. The older Astro/Laravel/demo folders outside this repository remain references; do not copy private configuration, SQL, backups or customer data from them into Git.

- Keep `daser-aquarius-hotel` as the theme directory and text domain; never rename it to `aquarius`.
- Preserve existing WordPress content on updates. Do not activate bookings, PMS writes, payments or production indexing without explicit authorization.
- Never commit tokens. WordPress GitHub credentials are configured only in the private server configuration or the updater admin form.
- Version all four components together using `release.json` and their WordPress headers. Build release ZIPs with `python scripts/build.py`; never use the repository source archive for WordPress updates.
- Run PHP lint and `php tests/updater.php` before a release. A local passing test does not verify GitHub authentication, Actions, or an end-to-end hosting update.
- Pushes do not deploy the site. Tags publish versioned artifacts; administrators choose when to update WordPress components.
- After each verified new version, commit and push to the authorized GitHub repository and publish the versioned release with all four installable ZIPs without asking again. Verify GitHub Actions and release assets. Functional acceptance testing takes place on the website after the WordPress update. Preserve maintenance mode and existing data. This standing publication authorization supersedes historical local-only publication restrictions. Real bookings and payments still require explicit administrative configuration and per-operation confirmation.
- The user has authorized this public repository at `serbanraiescu/daser_hotel_manager`. Never include private data or configuration. Hotel photos and brand assets retain their owners' rights; do not broaden their reuse license.
