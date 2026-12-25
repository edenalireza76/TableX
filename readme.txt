=== TableX ===
Contributors: alirezamoghimian
Tags: table, tables, responsive table, comparison table, pricing table
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.3.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Beautiful, responsive, SEO-friendly tables with a spreadsheet editor, a visual Design Studio, an Elementor widget and lossless TablePress migration.

== Description ==

TableX (Persian: جدولینو) builds clean, fast, responsive tables for content sites, shops, affiliate reviews and comparison pages.

**Editor**

* Spreadsheet-style grid: type to edit, keyboard navigation, multi-cell selection.
* Copy and paste directly from Excel and Google Sheets (multi-line cells included).
* Insert, delete and move rows and columns; hide rows or columns; merge and unmerge cells.
* Undo / redo, revisions with one-click restore, and protection against overwriting someone else's changes.
* Start from templates (comparison, pricing, specifications, schedule), a CSV/TSV file, or pasted HTML.

**Design Studio**

* 16 ready-made styles, including dark styles and a TablePress-like classic style.
* Over 30 design options: colors, typography, header styles, row layouts (standard, floating rows, boxed cells, minimal lines), borders, radius, shadows, hover effects, sticky header and first column.
* Mobile layouts: horizontal scrolling or rows stacked as cards, with your own breakpoint (container queries, so it also works inside columns and sidebars).
* Live preview for desktop, tablet and mobile; changes save automatically.
* Save your own styles as presets and set a site-wide default design.
* Custom CSS that is automatically scoped to a single table.

**Elementor**

* "TableX Table" widget: show any table, or build a table right inside Elementor by pasting cells.
* Every design option is available as a native Elementor control, plus Elementor typography.

**HTML and CSV**

* Paste the HTML code of any table to turn it into an editable table (header, footer, merged cells, links and images are kept).
* Export any table as clean HTML (copy the code or download a standalone file) or as CSV.

**Migrating from TablePress**

* Imports every TablePress table, verifies each cell with checksums and only then publishes it.
* TablePress data is only read, never modified.
* Optional manual or automatic sync, with conflict detection and revisions.
* After deactivating TablePress, existing `[table id=…]` shortcodes and TablePress Elementor widgets keep working with the imported tables.

**Performance and compatibility**

* Front-end CSS loads only on pages that contain a table. No JavaScript is added to the front end.
* Rendered tables are cached and refresh automatically when a table or design changes.
* Every name is prefixed (`tablex_`, `tbx-`) and all styles are scoped, so TableX does not interfere with themes or other plugins.
* Full Persian (fa_IR) translation included; the admin interface supports right-to-left languages.

== Installation ==

1. Upload the `tablex` folder to `/wp-content/plugins/`, or install the zip from Plugins → Add New → Upload Plugin.
2. Activate TableX.
3. Go to TableX → Add New to create a table, or TableX → Import to bring in your TablePress tables.
4. Insert a table with the `[tablex id="1"]` shortcode or the "TableX Table" Elementor widget.

== Frequently Asked Questions ==

= Does importing change my TablePress tables? =

No. TableX only reads TablePress data. Each table is copied to a hidden staging area, validated cell by cell, and published only if it matches.

= Can I remove TablePress after importing? =

Yes. With "TablePress compatibility" enabled (Settings → General), `[table id=…]` shortcodes and TablePress Elementor widgets render the imported TableX copies.

= Does TableX add JavaScript to my pages? =

No. Tables are rendered on the server as plain HTML with one small, scoped stylesheet that loads only where a table appears.

= Is my data deleted when I delete the plugin? =

Only if you enable "Delete all TableX data when the plugin is deleted" in Settings → General. It is off by default.

== Screenshots ==

1. Design Studio with live preview.
2. Spreadsheet-style table editor.
3. Create a table from a template, CSV or HTML.
4. TablePress import with verification.

== Changelog ==

= 0.3.2 =
* No <style> elements are printed in page markup: per-table design values are CSS custom properties in the wrapper's style attribute, and custom CSS is added through wp_add_inline_style().
* Every table cell is escaped at output time with wp_kses().
* All database queries use $wpdb->prepare() with %i identifier placeholders.
* Mobile card breakpoints are now a fixed set (480–1024 px) defined in the stylesheet.

= 0.3.1 =
* Escape all exception messages and Elementor widget output at the point of output (wp_kses with a table allowlist).
* Tested up to WordPress 7.2.

= 0.3.0 =
* Renamed to TableX (Persian: جدولینو). Data from earlier development builds is migrated automatically.
* New default style in the brand teal, plus new row layouts: floating rows, boxed cells, minimal lines.
* HTML import (paste a table) and HTML export (copy code or download a file).
* Redesigned settings: default design, general, rendering and performance, HTML tools, about.
* Complete Persian translation, including the JavaScript interface.

= 0.2.0 =
* Design Studio, site-wide default design, new Add New screen and the Elementor widget.

= 0.1.0 =
* Table editor and verified TablePress migration.

== Upgrade Notice ==

= 0.3.2 =
Output escaping and database hardening. Recommended for all users.

= 0.3.1 =
Security hardening: output escaping. Recommended for all users.

= 0.3.0 =
The plugin is now called TableX. Existing tables and settings are migrated automatically on activation.
