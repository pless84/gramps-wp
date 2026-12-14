# Gramps for WordPress

A WordPress plugin that shows a [Gramps](https://gramps-project.org) family tree on a WordPress site.

- **Two sources.** Connect live to a [Gramps Web](https://www.grampsweb.org) server, or import a file
  exported from desktop Gramps (Gramps XML `.gramps`, or GEDCOM `.ged`).
- **Public pages** under `/family-tree/`: person, family, ancestor and descendant charts, search, surname index.
  Templates can be overridden from a theme (`yourtheme/gramps-wp/person.php`, etc.).
- **Shortcodes and blocks:** `[gramps_person id="I0044"]`, `[gramps_tree id="I0044" type="descendants" generations="4"]`,
  `[gramps_search]`, `[gramps_surnames]`, and matching blocks in the editor.
- **Privacy:** records marked private are hidden. Visitors see people who may be alive (no death record and
  born less than 100 years ago, configurable) as "Living Surname", without dates, places, events or notes.
  Users with the `gramps_view_living` capability (administrators, editors) see everything.
- **Editing (Gramps Web only):** administrators can search people, change name, sex, birth and death dates,
  add notes, and add new people as children of a family. Changes are written to Gramps Web straight away.

Plugin code is in [`gramps-wp/`](gramps-wp); a Docker development stack is in [`dev/`](dev/README.md).

## Requirements

PHP 8.1+ with the sodium extension (standard since PHP 7.2), WordPress 6.4+, pretty permalinks.
Gramps Web: any recent version (uses `/api/token/`, `/api/people/`, `/api/families/`, `/api/search/`).

## Setup with Gramps Web

1. In Gramps Web, create a user with the **Guest** role for reading (Members and higher roles can see private records). Gramps Web then removes
   private records before they reach WordPress. For editing, create (or use) a user with the **Editor** role.
2. In WordPress: *Family tree → Settings*, enter the server address and both accounts, save, then *Test connection*.

Passwords and refresh tokens are stored encrypted with a key derived from the site's `AUTH_SALT`.
Answers from Gramps Web are cached (1 hour by default); saving the settings or editing a person clears the cache.

## Setup with a file

*Family tree → Import*, upload a `.gramps` or `.ged` file, then set the source to "A file" in the settings.
Importing replaces the previous import. For large files use WP-CLI: `wp gramps import family.gramps`.
GEDCOM files must be UTF-8 (ANSEL-encoded files are not supported; re-export from Gramps as UTF-8).

## Not included (yet)

Media/photos, sources and citations, places as their own pages, editing of places and other events,
and editing in import mode (change the tree in Gramps and import again).
