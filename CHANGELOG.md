# Changelog

Format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), versioning follows
[SemVer](https://semver.org/spec/v2.0.0.html). From 1.0.0 the public surface — the commands and
their options, the `Installer` interface, the catalog snapshot schema — is stable: a breaking
change needs a major version.

## [1.8.2] - 2026-12-27

Fixes to the installer's edge cases.

### Fixed

- The interactive `extra:list` reads the current releases of the extra you pick, as the other commands do.
- A `core/custom/composer.json` that is not valid JSON is left as it is. The command stops until you fix the file.
- Removing a Composer extra that another package requires now fails, names that package and keeps the files and providers.
- A Composer extra that only Packagist lists, or that no source lists, is shown as `unknown` instead of `verified`. Installing it needs no `--force`, as before. `--verified` no longer lists it.
- The version picker in the module keeps a version name with quotes whole.
- `extra:takeover` handles every row of an extra that is already installed or cannot be installed, not only the first.

## [1.8.1] - 2026-12-26

### Fixed

- The manager remembers the last open tab by the name of its pane, and several modules shared one name.
  After a later tab of another module this one opened blank until you clicked a tab.
  The pane has a name of its own now.

## [1.8.0] - 2026-12-26

### Changed

- The module's API asks for the same permission as its menu entry, `exec_module`. Planning,
  installing and removing also ask for `save_plugin`, which of the default roles only Administrator
  has. Give it to any other role that manages extras from the manager.

### Fixed

- `extra:install`, `extra:update`, the module and `extra:takeover` read the releases of a Composer
  extra from Packagist. The bundled snapshot answers only when Packagist does not; it used to decide
  the version and could downgrade a site. A pre-release no longer counts as the latest release.
- Without `--use-version` nothing is moved to an older release, and a constraint such as `^1.0` is
  kept instead of being replaced by an exact version.
- `extra:remove` and `extra:update` work on an installed extra no source answers for any more, such
  as one from a private repository or an archived one. The bare `extra:update` and the remove list
  no longer skip them.
- A failed Composer run puts `core/composer.lock` back along with the manifest and reinstalls what
  it names. The lock used to keep the change that the message called rolled back.
- A legacy removal that cannot delete a file fails and keeps the record of what is left, so it can
  be run again.
- `extra:update` of a legacy extra that is not installed installs nothing.
- `extra:takeover` leaves the elements a site already has, other than the rows it sets aside, instead
  of overwriting them. It looks the site's version up among the extra's tags, says when it installs
  another one, and lists what each adopted extra would write in `--dry-run`.

## [1.7.1] - 2026-12-24

The `extras-evolution` organisation has no repositories on GitHub any more, and the catalog stops
offering its packages.

### Removed

- The `extras-evolution` source from the shipped config and its ten packages from the bundled
  snapshot. Installing any of them failed with "no archive found". `roilafx/packagenavigator`, gone
  from both GitHub and Packagist, left the snapshot too. A published `config/extras.php` keeps its
  own list: delete the `Extras-Evolution` entry there.

### Fixed

- An organisation with no public repositories is reported as empty. The message used to blame the
  hourly limit on anonymous requests.
- The module names the folder where a legacy install keeps the files it overwrites,
  `core/storage/extras/backups`. It still mentioned the `.old` suffix that 1.7.0 dropped.

## [1.7.0] - 2026-11-19

The takeover no longer pairs a site row with a package found by name on Packagist, and a legacy
install keeps a record that removal can rely on.

### Changed

- `extra:takeover` matches a site row by name only to an extra the bundled snapshot or a configured
  `github-org` source holds. Packagist is open to anyone, so it no longer names a row; a Packagist
  package can still take one through `takeover.replacements`. The shipped config lists the GitHub
  organisations ahead of Packagist. A published `config/extras.php` keeps its own order.
- `extra:install`, `extra:update`, `extra:remove` and `extra:takeover` take the module's writer lock
  and stop with an error while it is held. `--dry-run` takes none. A lock file that cannot be opened
  now counts as held.
- Files a legacy install overwrites are backed up to `core/storage/extras/backups/<vendor>/<package>`
  instead of `<file>.old` beside them under `assets/`. `legacy.backup_suffix` now only names the rows
  a takeover sets aside, and `LegacyInstaller` no longer takes it.
- A legacy install stops at the first file, element or `setup.data.sql` statement that fails, and
  reports a failure. What it had written is recorded, so `extra:remove` takes it back.

### Fixed

- A file the site had before a legacy install, with the same bytes as the archive's copy, is no
  longer recorded as the extra's, so removal leaves it.
- An update merges the install record instead of replacing it. Files an older version brought are
  still removed, the site's original backup is kept, an unchanged file of the extra is overwritten
  without a backup, and a file you edited is left with a warning.
- Updating a plugin keeps its event priorities. Removal restores an element's properties, category
  and plugin events along with its code, as they were before the first install.
- A homepage from Packagist or an installed package's `composer.json` becomes a link only if it is
  `http` or `https`. A legacy version that does not look like a tag, branch or commit is refused.
- A Packagist or GitHub lookup that failed is no longer cached as empty for an hour.
- The test suite runs on PHPUnit 9 again, which the lowest dependency set resolves.

## [1.6.3] - 2026-11-03

### Fixed

- Composer runs inside `extras.composer.memory_limit` again. The limit was handed over as
  `COMPOSER_MEMORY_LIMIT`, which only `bin/composer` reads, and Composer runs in-process here, so an
  install was left with the CLI's own limit — 128M by default — and an update with dependencies
  died of it (`extra:install evolution-cms-extras/multifields` on a site with the shop). The limit
  is now set on the process for the run and put back after it.

## [1.6.2] - 2026-10-19

### Changed

- The module's endpoints answer in the shape the qmedia-by packages answer in: `{"success": true,
  "data": ...}`, or a refusal with its sentence in `message` and `errors` an empty object, where it
  used to sit under `errors.message`. A failed install keeps its notes and Composer's output under
  `data`, which the module prints under the sentence.

## [1.6.1] - 2026-10-15

### Security

- An install or a removal another site posted with a manager's session is refused. The module's
  endpoints checked only that a manager was signed in, so any page that manager opened could post
  to `/api/v1/extras/admin/extras/{vendor}/{package}`. A write — anything but GET, HEAD and
  OPTIONS — now answers 403 without `X-Requested-With`, which a form on another site cannot set and
  the module's jQuery always sends. A visitor who is not signed in gets 401 rather than 403.

## [1.6.0] - 2026-09-18

### Added

- A personal GitHub account works as a catalog source. GitHub answers 404 for
  `/orgs/<person>/repos` rather than listing what they have, so the `github-org` driver asks
  `/users/<person>/repos` when the organisation endpoint says there is none. Resolving a single
  coordinate already worked, because that goes through `/repos/<owner>/<repo>` — only listing and
  searching were blind. No such account ships as a source: a project adds the ones it wants.

## [1.5.1] - 2026-09-03

### Fixed

- The file and element counts a legacy extra reports printed as one run of digits. They are
  grouped by thousands now, the way the counts in the sibling packages' modules read.

## [1.5.0] - 2026-09-01

### Changed

- The manager module's stylesheet and script are written into its page instead of being
  published under `assets/modules/Extras`. Nothing of this package reaches the doc root any
  more, and `vendor:publish --tag=extras-assets` is gone with it — the install no longer has
  that step, and neither does an update.

### Fixed

- A module page that asked for a new version of an old file. The `?v=` was the modification
  time of the file in the package, and what the browser fetched was the published copy: an
  update that did not republish with `--force` changed the address and served the previous
  release's script under it. Nothing is published now, so the page and the code are the same
  release by construction.
- `composer stan` runs with a 1 GB memory limit, which is what analysing this package needs;
  without it `composer check` died halfway through.

## [1.4.1] - 2026-09-01

### Changed

- The code is unchanged from 1.4.0. Packagist names, for every version from 1.0.1 on, a commit
  this repository no longer holds: the history was rewritten, the tags moved with it, and the
  metadata kept the commits the tags used to point at. GitHub still serves such a commit by its
  sha, so an install goes through and unpacks the tree from before the rewrite — and the same
  install fails outright once GitHub collects the commit. A new tag is a version Packagist reads
  fresh, so `^1.4` resolves to a commit the repository has.

## [1.4.0] - 2026-08-31

### Changed

- An adopted extra no longer takes over the rows the site already had; the rows are set aside and
  it is installed beside them. Installing over them was the legacy format's own semantics — an
  installer finds its elements by name and writes into the row it finds — but it left a manager
  page on which nothing had visibly happened: the same names, all of them still on, and no way to
  see what the site had before. A row is now renamed with the `.old` suffix a backed-up file gets
  and switched off, and the extra installs into rows of its own. The old copy stays readable and
  exactly as it was, `--restore` deletes what was installed and gives it its name back, and a row
  that cannot be set aside — because something is called that already — stops its own step rather
  than being written over.
- `Updater` ships in `takeover.ignore`, so a takeover leaves it where it is.
  `extras-evolution/Updater` publishes no tag, so the adoption installed its default branch over
  the release Evolution ships, and the element that arrives carries no version in its description
  — which is where the core's own `OutdatedExtrasCheck` reads one. Every manager page then warned
  that `Updater (version )` was outdated and had to be updated from the Extras module, about a
  plugin this tool had installed a moment earlier.

## [1.3.0] - 2026-08-31

### Added

- `extra:takeover`, which puts what the legacy manager left on the site under this one. Evolution
  ships an extras module of its own — the page under `assets/modules/store` — and everything
  installed through it is a set of rows nothing can take back afterwards: the format has no
  uninstall, and this package refuses to remove what it has no record of. The command switches
  that module off, since this package is what replaces it; installs a legacy extra the site is
  already running through here, at the version it is running where the catalog publishes that
  one, so it gains a record and can be removed later; and switches off a row the catalog answers
  for with a Composer package, which is installed in its place. Nothing else is touched — an
  element whose description carries no version was typed into the manager rather than written by
  a package, and one the catalog cannot name has nothing to install in its place. Nothing outside
  the catalog is ever switched off — the legacy manager's own module is the one exception, and it
  is what the command exists for. A replacement this installation could not install is left out of
  the plan rather than failing it: Composer would refuse over the same `php` or `ext-*`
  requirement, and the row it would have replaced is better off running. So is one whose source
  turns out to hold no package at all, which only the download can say — nothing was attempted for
  it, so it is a row fewer in the takeover rather than a takeover that failed.
- `extra:takeover --restore`, which hands all of it back: what the takeover installed is removed
  through the installer that put it there, and every row it switched off comes on again. One
  install that fails takes the whole takeover with it, so a run that cannot finish leaves the site
  as it found it. `extras_takeover_records` is the ledger both directions read, which is why a
  removal has to restore before it rolls the migrations back rather than after.

### Fixed

- Removing a legacy extra put an overwritten element's code back and left its description as the
  extra had written it. The legacy format keeps the version in that field — `<strong>2.1</strong>`
  ahead of the text — so an element the site had before the install came back describing a version
  it was no longer running, and nothing could tell afterwards what it had said. Install records now
  carry the previous description beside the previous code, and a removal puts both back. A record
  written before this carries no description and restores the code alone, as it did.
- Installing a legacy extra over an element already on the site switched that element off. Rows
  under the same name with a different description are disabled as conflicts, and the row being
  written was one of them — a version bump is a description that changed — so the install landed
  the new code and left it dark. The row a write is for is no longer a conflict with itself.

## [1.2.1] - 2026-08-31

### Fixed

- Removing a Composer extra could leave the site with a provider naming a class that is no
  longer on disk. The removal asked Composer to resolve the whole tree, and Evolution requires
  `composer/composer` without an upper bound, so any release published since put Composer
  itself into the transaction — and `ComposerRunner` drives it in-process, out of the copy in
  `core/vendor`, so the run replaced the files it was executing from. It died reading its own
  `InstalledVersions.php` while writing `vendor/composer/installed.php`: Composer guards that
  read, but its error handler turns the warning into an exception before the guard is reached.
  By then the lock and the vendor tree had been rewritten, and a rollback that puts back only
  the manifest and the provider file undoes neither. A removal now asks for the package alone,
  the way `composer remove` does, and Composer stays out of its own transaction.
- The plan printed a published file as `assets//plugins/…` where a package publishes into the
  assets root and names no destination of its own.

## [1.2.0] - 2026-08-31

### Added

- A link to the repository on every row of the module. Legacy extras had one and Composer ones
  did not: a package declares a homepage only when its author bothered to, and the url Composer
  clones from — the one Packagist always carries — was never read. Both formats now carry a
  `repository` beside the homepage, the module marks it next to the name with the forge's own
  icon, and `extra:info` prints it. An installed package answers for itself, from the
  `support.source` of the copy in `core/vendor`, so the tab needs no network for it either.
- `repository` in the catalog snapshot, filled for every entry a source can name. The schema
  stays at 1: an older document loads with the field empty and its rows simply have no link.

### Changed

- A legacy extra's homepage is now the site its repository points at rather than the repository
  itself, which the new field carries. GitHub keeps that field as it was typed, so a value no
  browser could follow — a bare domain — is dropped instead of rendered into a link that would
  lead back into the manager.

### Fixed

- The module wrote urls straight into attributes with only `&`, `<` and `>` escaped, so a quote
  in a homepage — a field the catalog takes from whoever published the package — closed the
  attribute it sat in.

## [1.1.2] - 2026-08-28

### Fixed

- A legacy removal left its elements in Evolution's compiled cache. The rows went from the
  tables and the cache was not written again, so the plugins and modules kept being evaluated —
  and one whose files had gone with them made every manager request a fatal
  (`Failed opening required assets/modules/<extra>/…`). Both apply paths clear the cache now.

## [1.1.1] - 2026-08-28

### Fixed

- A composer extra could not be removed on a live site. The provider file was deleted only after
  the Composer run, so `package:discover` — Composer's post-autoload hook — booted the CMS off the
  compiled provider list and loaded a class the same run had just taken out of the vendor tree.
  Composer exited 255 over its own hook, the removal rolled back a manifest whose package was
  already gone, and the site was left with a provider file pointing at nothing. The provider file
  and the compiled list now go before Composer, and a failed run puts both back.
- A removal left the directories it emptied. An extra owns the tree it laid down and nothing else
  can tell those directories were its, so `assets/plugins/<extra>` and `assets/modules/<extra>`
  stayed behind after every file in them had gone. Both installers now take them with the files,
  up to the tree they were written into, and say how many.

## [1.1.0] - 2026-08-28

### Added

- A module in the manager. The package registers it itself and puts an **Extras** entry in the
  header, beside Modules rather than inside it — the Modules tab never lists it. It opens on two
  tabs: what this tool has installed, and the catalog, where the installed rows are marked and
  search and filters over format and installed state narrow the list.
- Install and removal from that page. The plan is rendered first — the same one `--dry-run` prints,
  including the files a removal will leave alone because they were edited — and the button appears
  only under a plan that can be applied. An extra with several published versions gets a picker; an
  unverified one needs a tick, which is what `--force` is on the console. A platform requirement
  the installation does not meet is refused outright, as Composer would refuse it.
- A lock around install and removal. A second request while one is running is answered `409`
  instead of starting a second Composer resolution over the same `core/vendor`; the page cannot
  grey out its own buttons for another tab.
- `vendor:publish --tag=extras-assets`, which lays the module's stylesheet and script into the
  doc root. The page needs it once per install and again after an update.

### Changed

- `illuminate/http`, `illuminate/routing` and `illuminate/view` join the requirements. The module
  ships endpoints and a Blade page; Evolution has all three already.
- `InstallRecord` declares `installed_at` and `updated_at`, which it always cast and never named.

### Fixed

- A legacy plan nobody applied left its unpacked archive behind. Planning downloads and unpacks the
  extra to see what it would write, and only `apply` cleaned up afterwards, so a `--dry-run`, a plan
  with nothing to do, a blocked plan and one that failed halfway each left a temp directory. The
  console now releases it in a `finally`, through the new `HoldsArchives`.

## [1.0.1] - 2026-08-28

Repository housekeeping; the package itself is unchanged from 1.0.0.

### Fixed

- The test workflow ran on pushes to `main`, a branch this repository does not have, so between
  pull requests nothing was checked at all. It follows `dev` now, like the rest of the family.
- The issue template pointed at `SECURITY.md` on `main` and answered 404.

### Changed

- The Packagist keyword is `evolution-cms`, the spelling everything else is published under; this
  package alone said `evolutioncms` and fell out of the neighbouring search results.

## [1.0.0] - 2026-08-18

First stable release. Everything below is relative to 0.2.0.

### Breaking

- `extra:list` run in a terminal shows the browsable list rather than the table; the previous
  default was the table. `--format` takes `auto` (the default), `list`, `table` or `json`, so
  `--format=table` asks for the old output explicitly.

  Nothing unattended changed. A pipe, a redirect, `--no-ansi` and `--no-interaction` all still
  get the table, and so does anything running with `CI` or `CONTINUOUS_INTEGRATION` set — a
  runner allocates a pty to get coloured logs, and a prompt there would wait for a keypress that
  never comes. The same guard covers every prompt, not just this one.

### Added

- An interactive mode. `extra:install`, `extra:update` and `extra:remove` called without a
  coordinate now open a filterable list — arrow keys to move, type to narrow, space to tick
  several, enter to confirm — instead of failing with "nothing to install". Picking an extra
  from the list also offers its published versions, and every plan is confirmed before it is
  written. Long steps (walking the catalog, running Composer) show a spinner.
- `extra:info` no longer requires a coordinate: without one it offers the catalog as a list.
  It used to answer `Not enough arguments (missing: "coordinate")`, which is Symfony's error,
  not an answer.
- `extra:list` browses: pick a row, read its card, then install, update or remove it right
  there — the plan is printed and confirmed as usual — or go back to the list; escape leaves.
- `extra:cache --clear` and `--rebuild-snapshot` ask before they destroy something. Clearing 39
  cached responses is minutes of re-walking the sources, and without `GITHUB_PAT` it runs into
  the anonymous rate limit; the snapshot rebuild overwrites a file that is checked in.
- `extra:help`: what the package is, the seven commands with the flags worth knowing, and the
  interactive keys — one screen, for someone meeting it for the first time. It reads the command
  names off the console application, so a command added later cannot go missing from it.
- A platform pre-flight check. An extra whose `require.php` the running PHP does not satisfy, or
  which needs an extension this PHP does not load, is now blocked while the plan is built —
  before the manifest is touched and before Composer resolves anything. Failing took a full
  Composer run and a manifest rollback; it now takes 0.2s and writes nothing. Plans separate the
  two kinds of objection, `blockers()` (overridable with `--force`) from `forbidden()` (not).

  `--ignore-platform-reqs`, named after Composer's own flag, is the way past it. The constraint
  comes from the catalog, which can be stale or wrong, so a check nothing could override would
  make a bad entry unfixable from here. No invocation that used to succeed fails now — Composer
  refused these already, just slower and after touching the manifest.
- The bundled snapshot's `require` was refreshed from Packagist: 20 of its 24 composer entries
  now carry a `php` constraint, where none did before. Nine of them publish only dev branches
  and had to come from Packagist's `~dev` endpoint — the same fallback `PackagistSource` uses.
- `Console\Ui`, one rendering layer for all seven commands: box-drawn tables, grouped status
  lines with `✔ / ▲ / ✖` marks, borderless key/value blocks, plan steps as a tree, and counts in
  a footer. `EXTRAS_ASCII=1` — and Windows outside Windows Terminal — falls back to ASCII.

### Changed

- `Console\ExtraPresenter` holds how one extra is drawn — table row, selector option, full card —
  so `extra:info` and `extra:list --browse` render the same card from one place.
- `extra:doctor` groups its checks (platform, composer, records, catalog) instead of printing one
  flat table, and wraps long details under a hanging indent.

### Fixed

- `extra:list --installed` listed what is installed by walking the catalog and keeping the
  entries marked installed, so its answer depended on Packagist and GitHub answering. A rate
  limit, an offline run, or a package pulled from Packagist silently shortened the one list that
  must always be complete. It is now driven by the manifest and the install records, with the
  catalog used only to describe what it finds; anything installed that the catalog does not list
  still appears, marked as such. The enumeration is a separate `EnumeratesInstalled` interface,
  so `Installer` itself is unchanged from 0.2.0 and an installer written against it still
  works — it simply contributes nothing to the installed list.
- The catalog dropped `php` and `ext-*` from an extra's requirements, keeping only the packages
  it depends on. Those are the two constraints that decide whether an extra can be installed at
  all, so a rebuilt snapshot carried everything except the part worth knowing in advance —
  `evolution-cms/etinymce` looked installable on PHP 8.2 right up to the Composer resolve.
  `extra:cache --rebuild-snapshot` now records them, and `extra:info` shows them.
- A failed Composer resolve printed only Composer's own wall of text, which opens with
  "Your requirements could not be resolved" and buries the cause in an arrow expression three
  lines down. Platform causes — a PHP constraint the installation does not meet, a missing
  extension, a package Packagist does not serve — are now stated in one sentence above the raw
  output. A genuine dependency conflict is left to Composer, which says it better than a
  paraphrase would.
- A blocked plan told the user to pass `--force`, which is unreachable from a menu — the command
  they ran may not even accept it. Interactively it now asks `Proceed anyway?`, defaulting to no;
  unattended it still points at the flag.
- Each prompt built its own terminal reader, and a reader holds the bytes it has read but not yet
  handed out. Typing ahead through a chain of prompts — browse, pick an action, answer — dropped
  everything typed before the next prompt opened. One reader per command now.
- Key columns were padded with `str_pad`, which counts bytes: a key holding a glyph or a
  Cyrillic word came out one column short per continuation byte and broke the alignment of
  everything under it.
- Reading a keystroke assumed one `fread` returned one key. Holding a key down, typing fast,
  pasting, or a terminal answering a query mid-stream all deliver several at once, and everything
  after the first was silently dropped. Input is now buffered and split key by key.

### Notes

- Interactivity is additive: passing coordinates, `--no-interaction`, a pipe, or a terminal
  without `stty` all take exactly the path they took before, so scripts and CI are unaffected.
  `extra:update` with no argument still means "everything installed" when unattended.
- `laravel/prompts` is deliberately not used: every version requires `symfony/console ^6.2`,
  and Evolution CMS 3.1 ships 5.4.

## [0.2.0] - 2026-08-07

### Fixed

- `extra:install` and `extra:update` could never run. Both declared their own `--version`, and
  Symfony defines that option on the console application; `Command::run()` merges the two
  definitions before parsing anything, so `InputDefinition::addOption()` threw
  `An option named "version" already exists` on every invocation, flag or no flag. The option is
  now `--use-version`. **Breaking:** scripts passing `--version` must be updated.
- The plan for a composer extra listed a `record <coordinate> as installed` step that nothing ever
  carried out — only `LegacyInstaller` applies `RecordWrite`. The step is gone; for a composer
  extra the manifest is the record, and `installedState()` reads it back. `extra:doctor` no longer
  looks wrong by reporting `0 record(s)` after a successful install.

### Added

- `CommandDefinitionTest` guards every command against option names Symfony reserves, both by
  reading the signature and by registering the command on a real `Application`. The existing tests
  missed the bug because they never went through `mergeApplicationDefinition()`.

## [0.1.1] - 2026-08-06

No behaviour changes. Released because the v0.1.0 tag was moved after publication and Packagist
still serves the commit it was first published from; this is the version to install.

### Added

- phpstan level 6 and php-cs-fixer, wired into `composer check` and CI.
- Issue and pull request templates, code of conduct.
- Release workflow that takes its notes from this file and fails when the tag has no entry.

### Changed

- README, SECURITY.md and CONTRIBUTING.md rewritten to drop the commentary and say what the tool
  does and where it will bite.
- Removed redundant guards that static analysis found: `is_array()` on values already known to be
  arrays, `array_values()` on lists.

### Fixed

- `ElementWriter::hasColumn()` called `getSchemaBuilder()` on `ConnectionInterface`, which does not
  declare it. It worked only because the concrete connection has the method.

## [0.1.0] - 2026-08-06

First release. Targets Evolution CMS CE 3.1.x.

### Added

- Commands: `extra:list`, `extra:install`, `extra:update`, `extra:remove`, `extra:info`,
  `extra:cache`, `extra:doctor`.
- Two installer adapters behind one interface: Composer packages of type `evolutioncms-*`, and
  legacy extras in the MODX Evolution Package format.
- Removal for both formats, including legacy, which has no uninstall of its own.
- Plan and apply split: operations are assembled in full before anything changes, which is what
  `--dry-run` prints.
- Install records tracking written files, created elements, applied SQL statements and the previous
  code of overwritten elements.
- Catalog built from a bundled snapshot, Packagist and GitHub organisations, with a file cache and
  `GITHUB_PAT` support.
- Per-extra compatibility status; anything not verified on Evolution CMS 3 needs `--force`.
- Bundled snapshot with 40 extras, 24 composer and 16 legacy.

### Known limitations

- The snapshot covers 16 of roughly 160 known legacy extras. The rest need
  `extra:cache --rebuild-snapshot` and a GitHub token.
- Every legacy entry ships as `unknown`; none has been verified on Evolution CMS 3 yet.
- Schema applied by a legacy extra is not rolled back on removal.

[Unreleased]: https://github.com/hkyss/evocms-extras/compare/v1.7.0...HEAD
[1.7.1]: https://github.com/hkyss/evocms-extras/compare/v1.7.0...v1.7.1
[1.7.0]: https://github.com/hkyss/evocms-extras/compare/v1.6.3...v1.7.0
[1.6.0]: https://github.com/hkyss/evocms-extras/compare/v1.5.1...v1.6.0
[1.5.1]: https://github.com/hkyss/evocms-extras/compare/v1.5.0...v1.5.1
[1.5.0]: https://github.com/hkyss/evocms-extras/compare/v1.4.1...v1.5.0
[1.4.1]: https://github.com/hkyss/evocms-extras/compare/v1.4.0...v1.4.1
[1.4.0]: https://github.com/hkyss/evocms-extras/compare/v1.3.0...v1.4.0
[1.3.0]: https://github.com/hkyss/evocms-extras/compare/v1.2.1...v1.3.0
[1.2.1]: https://github.com/hkyss/evocms-extras/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/hkyss/evocms-extras/compare/v1.1.2...v1.2.0
[1.1.2]: https://github.com/hkyss/evocms-extras/compare/v1.1.1...v1.1.2
[1.1.1]: https://github.com/hkyss/evocms-extras/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/hkyss/evocms-extras/compare/v1.0.1...v1.1.0
[1.0.1]: https://github.com/hkyss/evocms-extras/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/hkyss/evocms-extras/compare/v0.2.0...v1.0.0
[0.2.0]: https://github.com/hkyss/evocms-extras/releases/tag/v0.2.0
[0.1.1]: https://github.com/hkyss/evocms-extras/releases/tag/v0.1.1
[0.1.0]: https://github.com/hkyss/evocms-extras/releases/tag/v0.1.0
