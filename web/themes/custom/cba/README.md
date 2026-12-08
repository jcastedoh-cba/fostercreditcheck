# CBA Drupal Theme

Drupal Bootstrap child theme for Credit Builders Alliance.

## Twig editing workflow

Templates are grouped by feature under `templates/`: shared layout/navigation,
Basic pages, the isolated Paragraphs Demo, learning, resources, Paragraphs,
Events, Commerce and account overrides. Module presentation templates are
grouped similarly in their owning modules. Shared header/footer/sign-in markup
uses explicit partials, and the demo extends the page shell with its own hero.

See [the Twig editing guide](../../../../docs/twig-templates.md) for exact file
locations, ownership, demo scope, cache rebuilds and verification commands.

## Current style editing workflow

All shipped CSS is generated from `assets/sass/`. Shared elements live in
`global/`; Paragraph layouts in `paragraphs/`; page structure in `layout/`;
feature layouts in `features/`. Edit Sass, run `npm run build`, then
`npm run check:styles`. Use `npm ci` for a fresh setup. The build covers all
theme libraries plus the Events module asset and fails on compilation errors.

See [the editing/build guide](../../../../docs/theme-styles.md) for the source
map, DDEV commands, button variants and compatibility/cascade details. The
version notes below describe the theme's history.

## Version baseline

- v1.0: initial renamed `cba` Bootstrap child theme baseline.
- v1.3: adds Gulp/Sass structure, moves compiled CSS/JS into `assets`, adds local fonts, and simplifies Drupal regions to only the sections currently needed.

## Theme folder

Place this folder here:

```text
themes/custom/cba
```

The Bootstrap parent theme should be available as:

```text
themes/contrib/bootstrap
```

## Regions

This theme intentionally keeps regions lean:

- Utility bar
- Header
- Primary menu
- Content
- Footer: Brand
- Footer: More about CBA
- Footer: Members menu
- Footer: Get in touch
- Footer: Social links
- Footer bottom
- Footer: Transparency seal
- Disabled / hidden blocks

Put unused Drupal default blocks, such as `Powered by Drupal`, in the `Disabled / hidden blocks` region. The page template does not render that region.

## Navigation baseline

The navigation follows the live Training Institute site:

- Utility menu: the reusable preheader links shown across CBA themes. The
  `Utility Menu` block stays available and can be disabled per theme from
  Block layout or hidden with CSS without deleting the menu.
- Main menu: About CBA, Membership Info, FAQ, Calendar, Quicklinks, and My
  Courses.
- Quicklinks: CREDIT AS AN ASSET™ Trainings, Most Recent Webinar,
  Reporter-Specific Courses, and My Account.
- Footer menus: CBA Websites and Policies and Notifications.
- Footer blocks: editable brand, public CBA contact details, social links,
  copyright, and Candid/GuideStar transparency seal blocks.

Menu links are editable `menu_link_content` entities and footer content is
editable Basic block content. The initial defaults are seeded by the
`cba_training_content` module only when missing, so later Drupal UI edits are
preserved. Existing local routes are used where available; same-site pages
that have not been migrated yet intentionally use Drupal's front page
(`<front>`). Public registration remains controlled by Drupal's
`user.settings:register` setting.

The approved Quicklinks update replaces its old placeholders with the existing
local training overview and filtered reporter-course search. Most Recent Webinar
uses a public sign-in entry to the migrated recording; membership access is checked
after login. The redundant My Account child is disabled; separate top-level
account/cart controls remain.
See `docs/quicklinks.md` for current destinations and the explicit update script.

## Homepage section styles included

The Sass/CSS targets the section patterns visible on the current CBA homepage:

- Hero banner
- Intro/text sections
- Text + image sections
- Card groups
- Service cards
- Testimonial
- Office-hours CTA
- Training promo style blocks
- Stats group/stat item
- Marketplace/image CTA band
- Newsletter CTA
- Footer columns

## Gulp / Sass

Install dependencies from inside the theme folder:

```powershell
npm ci
```

Build compiled CSS:

```powershell
npm run build
```

Watch Sass during development:

```powershell
npm run watch
```

Every top-level `assets/sass/cba*.scss` entry builds its corresponding library.
The Events entry builds the module's existing `css/events.css`. Check that all
generated assets match their source with `npm run check:styles`. See the editing
guide above for the full source map and DDEV commands.

## PowerShell Drupal setup

```powershell
drush cr; drush theme:enable cba; drush config:set system.theme default cba -y; drush cr
```

If the theme is already enabled, just rebuild cache after replacing the folder:

```powershell
drush cr
```


## v1.3 Sass module update

This version replaces legacy Sass `@import` loading with modern `@use` module loading. This removes the Dart Sass deprecation warnings introduced for `@import` in Dart Sass 1.80+ and keeps the theme ready for Dart Sass 3.x.

Useful commands:

```powershell
npm ci; npm run build
```

The current sources already use Sass modules; no migrator is required.

## v1.5 header/navigation styling update

This iteration tightens the Drupal header and utility navigation against the CBA WordPress reference screenshot and the current Drupal HTML output.

### Included changes

- Restyled the utility menu as a light gray top bar instead of the previous dark blue block.
- Added a dedicated `menu--utility-menu.html.twig` template for cleaner utility menu classes.
- Added Marketplace-specific utility link class support for the rounded white pill treatment.
- Restyled the primary header row to match the WordPress reference spacing: logo left, navigation centered/right on a white row.
- Adjusted logo sizing to better match the current CBA logo proportions.
- Restyled the Drupal `menu--main.html.twig` output for uppercase CBA navigation links.
- Added dropdown styling compatible with the existing custom menu template.
- Added `vendors/_tb-megamenu.scss` so TB Mega Menu can inherit the same visual language when enabled.
- Hid the default RSS feed icon output shown at the bottom of the empty Drupal frontpage.

### Rebuild assets

```powershell
cd .\web\themes\custom\cba; npm ci; npm run build; drush cr
```

## v1.5 notes

This iteration fixes the first header QA pass from Drupal screenshots:

- Restores proper hidden behavior for the Skip to main content link until focused.
- Removes default body margin/padding that caused left/right gutters.
- Stops rendering Drupal site name and slogan in the branding block.
- Constrains standard inner content to a 1200px centered wrapper while keeping the page shell full width.
- Tightens utility menu scope so CBA utility styles do not bleed into contextual/admin controls.
- Improves top-level menu active/hover state while child dropdowns are open.
- Refines submenu hover states and parent highlighting.


## v1.5 notes

- Fixed fallback utility menu rendering when Drupal outputs a standard `ul.menu` instead of the custom utility menu template.
- Tightened utility menu selectors so header styling does not affect contextual/admin controls.
- Fixed submenu chevron overflow by positioning submenu arrows inside the link box.
- Added global border-box sizing to prevent padded menu links from expanding past their intended width.


## v1.6 notes

This iteration fixes the utility menu alignment and contextual admin links:

- Centers the Utility Menu inside the gray top bar.
- Scopes utility menu selectors to the actual top-level menu only.
- Prevents Drupal contextual admin links from being styled as utility menu items.
- Preserves normal contextual behavior so the admin trigger appears only as Drupal intends.

## v1.7.1 footer variations

This theme now includes two footer style variations selected from the Drupal theme settings page:

- **Main CBA footer** (`main`): three-column footer for the main Credit Builders Alliance site.
- **Microsite footer** (`microsite`): compact branded footer for related sites such as Foster Credit Check and Rent Reporting Center, with space for a logo/about block, supporting links, contact text, and a disclaimer/copyright bottom row.

Configure at:

```text
Appearance > Settings > CBA > CBA footer > Footer variation
```

The footer still uses the same Drupal regions:

```text
Footer: More about CBA
Footer: Members menu
Footer: Get in touch
Footer bottom
```

Use block placement to control the actual footer content per site, and use the theme setting to control the visual layout.


## User profile foundation

Theme 1.9.0 adds the CBA account dashboard and editable local profile interface for module v2026.07.19. The existing post templates remain locked.
