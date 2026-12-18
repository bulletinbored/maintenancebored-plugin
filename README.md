# maintenancebored

A small bulletinbored plugin that shows a branded **coming soon** or **maintenance** page to visitors while authenticated administrators can keep using the forum.

## Install or update

1. For a fresh install, go to **Admin → Plugins** and upload the ZIP.
2. If replacing version 1.0.0, disable the old plugin first and overwrite the contents of `plugins/maintenancebored/` using the hosting file manager. The ordinary ZIP installer refuses packages that are already installed. Alternatively remove the old plugin and reinstall if you do not need to preserve its settings.
3. Enable **maintenancebored**.
4. Open **Admin → Extensions → Coming soon / manutenzione** in the sidebar (direct URL: `/admin/maintenancebored`).
5. Customize the site name, tagline and message; choose a mode; save.
6. Test in a private/incognito browser window. Do not log out until you have verified `/login` works.

By default, enabling the plugin activates the public coming-soon page immediately. An explicitly saved inactive setting is preserved across upgrades and re-enabling; use the switch in the settings page to turn it on again. To reopen the forum while keeping the settings accessible, switch off **Attiva la pagina pubblica** and save.

The settings page uses the native admin header, sidebar, footer and Bootstrap styles. The sidebar entry is visible to administrators while the plugin is enabled. No core modification is required.

## Modes

- **Coming soon:** returns HTTP `200` with `noindex`/`nofollow` and no-store headers.
- **Maintenance:** returns HTTP `503` with `Retry-After: 3600`, `noindex`/`nofollow`, and no-store headers.
- **Admin bypass:** validated admin login sessions use the entire normal forum. The login, password-recovery and logout endpoints remain accessible to non-admins.
- **JSON clients:** requests asking for JSON receive HTTP `503` and a JSON error instead of HTML.

## Important limitations

This plugin runs in the standard `index.php` request flow. It **does not block files served directly by the web server or separate PHP entry points**, such as `install.php`, `api/install.php`, uploaded files, direct plugin PHP endpoints or static assets. It is an **application-level visibility gate**, not a whole-server security barrier. Disable or protect installers and independently exposed endpoints separately.

A logged-in admin can turn off the public page at any time using `/admin/maintenancebored`. In an emergency, disable the plugin using `data/plugins.json`, or rename the `plugins/maintenancebored` directory using the hosting file manager.

The plugin does not change the core, database schema, forum content or theme, and its own public page is deliberately independent of the installed theme. If using a CDN, purge cached responses after enabling/disabling.

## Compatibility

Designed for bulletinbored with PHP 8.1+ and the current plugin manager (`PluginManager::loadEnabled`, `getSetting`, `setSetting`, `registerRoute`, `addHook`). The 1.0.1 changes were checked against the core's plugin hooks, router and admin templates, and ZIP contents were validated. PHP runtime tests and a live installation test remain to be done.

License: 0BSD.
