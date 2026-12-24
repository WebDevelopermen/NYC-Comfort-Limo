# NYC Comfort Limo website

WordPress website with a 3D map of New York, a booking form and online price estimates.

| Folder | What it is |
|---|---|
| `luxury-chauffeur-3d/` | The theme: design, templates and the 3D map (Three.js, GSAP). `dist/` is the finished build, `src/` the source. |
| `nyc-comfort-core/` | The plugin: vehicles, prices, booking requests, emails, map data, redirects and the page content (`seed/`). |

GitHub only stores this code. WordPress needs a host with PHP, so GitHub Pages cannot run it.

## Install on WordPress

Needs WordPress 6.6 and PHP 8.1 or newer. Try it on an empty or staging site first, and make a backup.

1. Copy `nyc-comfort-core/` to `wp-content/plugins/` and activate **NYC Comfort Core**.
2. Copy `luxury-chauffeur-3d/` to `wp-content/themes/` and activate it.
3. Open **Business Settings, Content import** in the admin area and run the import. It creates the pages, vehicles, questions and menus.

## Run it on your computer

Needs Node.js 22.12 or newer.

```
cd luxury-chauffeur-3d
npm install
npm run wp
```

Open http://127.0.0.1:9400 and run the content import once. After a change in `src/`, run `npm run build`.

## Settings that are not in this repository

Mail password, map key and Stripe keys are typed in the WordPress admin area. Never add them to the code. Online booking stays closed on a public site until **Licensing is verified** is ticked in Booking Settings.

## Sources

Three.js (MIT), GSAP (GreenSock standard license), Overpass font (SIL OFL 1.1), OpenStreetMap contributors (ODbL), NYC Open Data, OurAirports and Natural Earth (public domain). The logo, photos and texts belong to NYC Comfort Limo or their owners and are not covered by the code license (GPL-2.0-or-later).
