# Diagram engines

UML and BPMN diagrams are drawn in the browser by two third-party engines:

| Engine | Package | Used by | License |
|---|---|---|---|
| `plantuml` | `@plantuml/core` 1.2026.8 | `divengine_modeler_uml` | PlantUML is MIT. `viz-global.js` contains Viz.js (MIT) with **Graphviz 14.1.1 (EPL-1.0)** and Expat (MIT) in object code form. `plantuml.js` contains **Smetana**, PlantUML's port of the Graphviz `dot` layout, whose upstream sources carry Graphviz's EPL-1.0 notices. |
| `bpmn-js` | `bpmn-js` 18.30.1 | `divengine_modeler_bpmn` | bpmn.io license: MIT plus a clause that the bpmn.io watermark shown in rendered diagrams must not be removed or changed and must stay fully visible. |

**Divengine Studio does not include these engines.** They are not part of the
repository or of its releases, by the maintainer's decision on #89: Studio does not
distribute them, so whether their licenses are compatible with distributing them together
with Studio under GPL-3.0-or-later is not decided here. A site operator who wants UML or
BPMN diagrams installs them separately, under their own licenses, with
`scripts/install-engines.php`.

Everything else in Studio works without them, and so do the other diagram notations.

## Install

From the site root (the directory with `composer.json`):

```bash
php scripts/install-engines.php            # both engines
php scripts/install-engines.php plantuml   # or one of them
vendor/bin/drush cache:rebuild
```

The script:

1. downloads the exact npm tarball named in
   `web/modules/custom/divengine_modeler/engines.json`, over HTTPS, from
   `registry.npmjs.org`;
2. refuses it unless its SHA-512 matches the npm integrity recorded there;
3. takes only the files the engine needs, and refuses them unless each one matches its
   recorded SHA-256;
4. writes them to `web/libraries/<engine>/`, replacing a previous installation as a whole,
   with `ENGINE.json` (package, version, integrity, time) and `NOTICE.md` (licenses and
   source locations) next to them.

It changes nothing when a check fails. Without network access, download the tarballs by
other means and pass their directory: `php scripts/install-engines.php --from=/path`. The
same checks apply.

The engines are then served by the site itself, from `web/libraries/`. Studio never loads
them from a CDN or another site, and rendering never fetches anything.

## Check

```bash
php scripts/install-engines.php --check
```

verifies the installed files against the manifest. The status report
(**Reports › Status report**) shows the same, one line per engine whose module is
enabled.

## Without an engine

- Existing diagrams are still shown, from the SVG preview stored when they were saved.
- Opening the editor shows the diagram source for UML, and a message that the engine is
  not installed. Diagrams of that notation cannot be rendered or edited visually, and new
  previews are not generated.
- The status report shows a warning with the command above.

## Updating Studio

Studio pins one version of each engine. When a Studio update changes a pinned version,
its changelog says so, and the status report warns until the script is run again. Until
then the old version is not served.

Sites that were installed before the engines were removed from the repository lose them
when the code is updated: run the script after `composer install` (see the changelog).

## Licenses and responsibilities

This is not legal advice.

- The engines are third-party software. Their licenses apply to whoever installs and
  serves them; `NOTICE.md` in each engine directory lists the licenses and the source
  locations, and the package `LICENSE` is kept next to the files.
- Installing them with this script does not change their licenses. In particular, it does
  not settle whether serving them to other people's browsers, together with Studio's own
  scripts, is a distribution with obligations, for example the source availability that
  EPL-1.0 requires for Graphviz object code. Operators of sites used by third parties
  should assess this for their case.
- The bpmn.io watermark must stay visible in the editor and the viewer. Studio does not
  hide or cover it.
