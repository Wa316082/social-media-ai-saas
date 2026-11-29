# Socirova — complete project documentation package

**As of 29 November 2026.** This is an implementation-aware project handbook grounded in the prior delivered Laravel module sources and the user's reported passing tests. It is not a direct scan of the Windows git repository or proof of live payment processing.

## Start here

1. `Socirova_Master_Project_Documentation.pdf` — complete business, architecture, API, database, code and roadmap handbook.
2. `Socirova_All_System_Flowcharts.pdf` — 13 full-page charts for backend, admin, Next.js customer web, React Native mobile and payment activation.
3. `Socirova_Master_Project_Documentation.docx` — editable handbook.
4. `Socirova_Master_Project_Documentation.md` — plain-text Git-friendly documentation.
5. `diagrams/*.mmd` — Mermaid source, useful for GitHub Markdown or Mermaid Live Editor.
6. `diagrams/*.dot` — Graphviz source.
7. `diagrams/*.png` and `*.svg` — visual chart exports for presentations/docs.

## Built versus planned

**Built/tested in preceding steps:** Laravel 13, MySQL tenancy foundation, Filament 5 Super Admin, platform staff and invite permissions, plan catalog, pricing and entitlements, six-tab business settings, subscription/trial foundation, SSLCOMMERZ sandbox verification and verified payment activation.

**Not yet complete:** Customer Next.js portal, React Native screens, live merchant readiness, renewals/invoices, usage ledgers/credit consumption, AI content worker, social OAuth/publishing and analytics. Where a flow covers these, it is labeled **PLANNED**.

## Editing diagrams

- Mermaid: open a `.mmd` file in Mermaid Live Editor or a code editor with a Mermaid preview extension. The generated Mermaid is structurally equivalent to the PNG, but layout may differ.
- Graphviz: `dot -Tsvg diagrams/09_ipn_fulfillment.dot -o flow.svg`

## Test safety

Use `social_ai_saas_test` for `RefreshDatabase` tests. Never run `migrate:fresh` on main `social_ai_saas`.
