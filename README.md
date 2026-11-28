# 1. JC Passau – WordPress plugin

Club-specific extensions for the website of 1. JC Passau. Adds its own admin menu **1. JC Passau** with one subpage per feature.

## Features

### Schulferien (school holidays)
`1. JC Passau → Schulferien` syncs the Bavarian school holidays of the selected year (current year or next year) into [Squadeno](https://wordpress.org/plugins/squadeno-club-sports-manager/) closures (`csmgr_schliesszeit`, scope: all sports). Squadeno then hides the regular trainings in those periods.

- Source: the official iCalendar feed of the Bavarian Kultusministerium, `https://www.km.bayern.de/ferientermine-abonnieren` (linked from [km.bayern.de/termine/ferien-und-feiertage](https://www.km.bayern.de/termine/ferien-und-feiertage)). An event belongs to the year in which it starts, so Christmas holidays count for the year they begin in. `DTEND` is exclusive in iCal, so it is stored minus one day, because Squadeno's `bis` is the inclusive last day. If the feed fails, an error is shown and nothing is changed.
- Single days off school such as Buß- und Bettag are optional (a checkbox; the choice is remembered).
- Each closure stores `km:<UID>` of the feed event in `_jc_passau_ferien_slug`. Re-running the sync for a year is safe and picks up a changed decision:
  - missing holidays are created,
  - imported closures whose dates changed in the feed are corrected (title and scope are left alone),
  - imported single days are moved to the trash when the checkbox is turned off.
- Closures that are no longer in the feed are kept, because the feed only covers a window of years. Closures created by hand are never touched.
- Closures imported earlier from ferien-api.de are adopted by their start date and switched to the new slug, so they are not duplicated.
- Requires Squadeno to be active, and the capability `edit_others_csmgr_schliesszeiten` (Squadeno roles "Vereinsverwaltung" / "Termine", administrators).

## Requirements
WordPress 6.7+, PHP 8.1+, Squadeno.

## Structure
```
1-jc-passau.php            plugin header, bootstrap
src/Admin/Menu.php         top-level menu + overview page
src/Ferien/Importer.php    ICS fetch/parse, closure sync
src/Ferien/ImportPage.php  admin page, form handler
```
No Composer and no build step: the repository is the plugin, so a `git checkout` of a tag is a complete deployment.

## Adding a feature
Create `src/<Feature>/`, require it in `1-jc-passau.php` and register its page with `add_submenu_page(\JcPassau\Admin\Menu::SLUG, ...)` on `admin_menu`. The overview page lists it automatically.

## Deployment
Deployed by the Ansible repo (`playbooks/wordpress_plugin.yml`): a checkout of the tag in `wordpress_plugin_version` to `wp-content/plugins/1-jc-passau`.

To release:
1. Bump `Version:` in `1-jc-passau.php`.
2. Tag the commit `vX.Y.Z` and push the tag.
3. Bump `wordpress_plugin_version` in the Ansible host_vars.

Activate the plugin once by hand in WP admin.

## License
GPL-2.0-or-later
