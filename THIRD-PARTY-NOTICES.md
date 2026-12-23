# Third-party notices

Divengine Studio is licensed under GPL-3.0-or-later (see [LICENSE](LICENSE)). This
repository also distributes the third-party browser libraries listed below, unmodified,
each with its own license file. Drupal core, contributed modules and other Composer
packages are **not** part of this repository: `composer install` downloads them, each
under its own license.

Audit of 2026-11-02 (#89). Every vendored file was compared byte for byte with the file
in the upstream npm package of the stated version and found identical. Since 2026-12 the
PlantUML and bpmn-js engines are no longer vendored (see below).

## Bundled browser libraries

| Library | Version | Location | License | Status |
|---|---|---|---|---|
| highlight.js | 11.11.1 | `web/modules/custom/divengine_source/js/vendor/highlightjs/` | BSD-3-Clause | Compatible |
| CodeMirror 6 (15 bundled packages) | 6.0.2 | `web/modules/custom/divengine_modeler_uml/js/vendor/codemirror/` | MIT (`LICENSES.txt`) | Compatible |
| elkjs | 0.12.0 | `web/modules/custom/divengine_database/js/vendor/elkjs/` | EPL-2.0 OR GPL-3.0-or-later | Compatible (GPL-3.0-or-later option) |
| JointJS (`@joint/core`) | 4.3.3 | `web/modules/custom/divengine_database/js/vendor/jointjs/` | MPL-2.0 | Compatible (MPL-2.0 section 3.3) |
| OWL (`@odoo/owl`) | 2.8.3 | `web/modules/custom/divengine_database/js/vendor/owl/` | LGPL-3.0-only | Compatible |

Each directory has the upstream license text and a `PROVENANCE.md` with the package,
tarball, integrity hash and the files taken from it.

"Compatible" records the license terms and the reason above. It is not legal advice.

## Diagram engines (not distributed here)

PlantUML and bpmn-js, the engines of the UML and BPMN notations, are **not** part of this
repository or its releases. This is the maintainer's decision on #89 (2026-12-23): Studio
does not distribute them. Whether their licenses are compatible with distributing them
together with Studio under GPL-3.0-or-later is therefore not a question for this
repository, and it is not answered here. A site operator who wants those notations
installs them separately, under their own licenses, with `scripts/install-engines.php`,
which verifies each file against `web/modules/custom/divengine_modeler/engines.json`; see
[docs/engines.md](docs/engines.md).

| Engine | Version | Installed to | License | Notes |
|---|---|---|---|---|
| PlantUML (`@plantuml/core`) | 1.2026.8 | `web/libraries/plantuml/` | MIT | `plantuml.js` contains Smetana, PlantUML's port of the Graphviz `dot` layout; its upstream sources carry Graphviz's EPL-1.0 notices. |
| Viz.js, inside PlantUML's `viz-global.js` | 3.24.0 | same | MIT | Contains Graphviz 14.1.1 (EPL-1.0) and Expat (MIT) in object code form, without the EPL-1.0 text or a source offer. Graphviz source: <https://gitlab.com/graphviz/graphviz>. |
| bpmn-js | 18.30.1 | `web/libraries/bpmn-js/` | bpmn.io license | MIT with a clause that the bpmn.io watermark must not be removed or changed and must stay fully visible. |

Open questions, for operators who serve these engines to other people: whether serving
them in the same page as Studio's GPL code is a distribution with obligations, such as
the source availability EPL-1.0 requires for Graphviz object code, and whether the
watermark clause is an acceptable attribution term under GPL-3.0 section 7(b). They are
not resolved here and are not legal advice.

## Composer dependencies (not distributed here)

For reference, `composer licenses --no-dev` on 2026-11-02:

| License | Packages |
|---|---|
| MIT | 65 |
| GPL-2.0-or-later / GPL-2.0+ | 13 |
| BSD-3-Clause | 6 |
| BSD-2-Clause | 3 |
| GPL-2.0 | 1 |

The single `GPL-2.0` package is `e0ipso/shaper`, which the optional MCP stack pulls in
through `drupal/jsonrpc`. It declares the deprecated `GPL-2.0` identifier (GPL-2.0-only)
with no "or later" statement. Anyone who redistributes a built Studio site that includes
the MCP stack should take this into account.
