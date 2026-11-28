# 1. JC Passau – WordPress plugin

Club-specific extensions for the website of 1. JC Passau. Adds its own admin menu **1. JC Passau** with one subpage per feature.

## Features

### Schulferien (school holidays)
`1. JC Passau → Schulferien` imports all Bavarian school holidays of the selected year (current year or next year) as [Squadeno](https://wordpress.org/plugins/squadeno-club-sports-manager/) closures (`csmgr_schliesszeit`, scope: all sports). Squadeno then hides the regular trainings in those periods.

- Source: [ferien-api.de](https://ferien-api.de) (`/api/v1/holidays/BY/<year>`). There is no fallback: when the API fails or is rate-limited, an error is shown and nothing is created.
- Idempotent: each imported closure stores the API slug in `_jc_passau_ferien_slug`, so already imported holidays are skipped. Closures created by hand are never touched, and nothing is ever deleted.
- Requires Squadeno to be active, and the capability `edit_others_csmgr_schliesszeiten` (Squadeno roles "Vereinsverwaltung" / "Termine", administrators).

## Requirements
WordPress 6.7+, PHP 8.1+, Squadeno.

## Structure
```
1-jc-passau.php            plugin header, bootstrap
src/Admin/Menu.php         top-level menu + overview page
src/Ferien/Importer.php    API fetch, closure creation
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
