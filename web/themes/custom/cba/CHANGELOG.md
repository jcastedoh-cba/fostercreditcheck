## 1.10.1

- Converts the LMS update into a complete CBA theme package based on v1.9.6.
- Adds Course, Lesson, Course Module, Lesson Activity, Quiz Activity,
  LMS Quiz, compact Quiz Question, and Flip Card templates.
- Adds the `cba/lms` CSS/JS library.
- Fixes the v1.10.0 overlay deployment that could corrupt `cba.info.yml`
  or copy templates/assets into the wrong nested directories.

## 1.9.6

- Forces breadcrumb and local-task spacing inside the CBA 1200px container so they align with node content.
- Adds Bootstrap-compatible Views pagination styling for `.pagination` and `.js-pager__items`, in addition to Drupal `.pager__items`.
- Removes pagination bullets and styles active, hover, first/previous/next/last controls.

## 1.9.5

- Adds consistent horizontal padding to breadcrumbs and Drupal local-task
  tabs on Organization, Webinar, Additional Resources, and
  Toolkits/Tipsheets/Documents nodes.
- Increases vertical separation between breadcrumbs, tabs, and page content.
- Adds responsive Drupal Views pager styling with no bullets, centered page
  controls, active-page treatment, and styled First/Previous/Next/Last
  controls.

## 1.9.4

- Tightens breadcrumb and local-task spacing so both align with the 1200px page container.
- Adds breadcrumbs for Webinars, Additional Resources, and Toolkits/Tipsheets/Documents.
- Links the second breadcrumb item to each content type directory View.
- Adds responsive card styling for the four CBA directory Views.

# CBA Theme Changelog

## 1.9.3

- Styles Drupal breadcrumbs as a compact horizontal navigation trail.
- Removes the browser's numbered/bulleted list styling from breadcrumbs
  and local task tabs.
- Styles View, Edit, Delete, Revisions, and Devel local tasks as responsive
  tabs with a clear active state.
- Corrects Organization breadcrumbs to:
  Home > Organizations > Organization name.
- The Organizations breadcrumb links to Drupal's Organization-filtered
  content administration listing.
- Organization edit, delete, and revision routes append their operation to
  the breadcrumb trail.

## 1.9.2

- Shows the migrated last sign-in on the account dashboard.
- Improves read-only Organization information on the user profile.
- Retains editable user profile-photo presentation and account styling.

## 1.9.1

- Adds a dedicated Organization full-node template.
- Adds a responsive Organization identity header, logo treatment, address,
  phone, and website cards.
- Restricts EIN and Salesforce identifiers to authorized staff rendering.
- Adds an internal-record status badge and responsive Organization styling.

## 1.9.0

- Adds the local user account dashboard and profile editing interface.
- Adds responsive sidebar navigation for profile, addresses, courses, certificates, notifications, and password.
- Adds read-only email and Organization presentation for future Salesforce ownership.
- Adds empty-state layouts for the future course-progress and certificate migrations.
- Does not change the locked Additional Resources, Toolkits/Tipsheets/Documents, or Webinar Twig templates and CSS.

## 1.8.3

- Removes underlining from Font Awesome resource icons while retaining
  underlined resource titles.
- Adds Additional Resources-specific grouped list styling.
- Adds centered action-button styling for source Beaver Builder buttons.
- Adds full-width embedded PDF styling for Additional Resources pages.
- Does not change the Webinar or Toolkits/Tipsheets/Documents node layouts.

## 1.8.2

- Makes video, title, body, divider, document viewer, resources, and
  download layouts full width.
- Centers and refines the document divider.
- Adds Font Awesome Free to post templates.
- Replaces custom SVG icons for resources, documents, slides, transcripts,
  email links, telephone links, and web links.

## 1.8.1

- Hides Drupal field labels from the post frontend.
- Expands post content to the same 1200px container used by the header.
- Enlarges the site logo and aligns the post content with the header.
- Left-aligns titles, summaries, body text, documents, videos, and resources.
- Removes previous/next post navigation.
- Moves Categories to the bottom and renders them as unlinked labels.
- Removes the Members only frontend badge.

## 1.8.0

- Added full-node templates for Additional Resources,
  Toolkits/Tipsheets/Documents, and Webinars.
- Added Paragraph templates for Additional Resources, individual
  resources, presentation slides, and video transcripts.
- Added responsive PDF and Vimeo presentation layouts.
- Added Categories, member-access labels, and previous/next post
  navigation.
- Added `cba/posts` styles scoped to the post-only migration stream.

## 1.7.4

- Existing CBA Bootstrap subtheme baseline.
