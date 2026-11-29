# SOCIROVA — MASTER PROJECT DOCUMENTATION
**Business operations · Backend code map · Web & mobile flowcharts · Security · Database · Roadmap**
Version 1.0 — 29 November 2026


---


# How to read this handbook

This document explains the business we are building and the code modules developed so far. It is intended for the product owner, backend developers, frontend developers, mobile developers, QA, and operations staff.

> **Important:** Evidence scope: this handbook is based on our conversation, your reported passing tests, and the previously supplied Laravel module ZIP source. It is NOT a fresh scan or production audit of the private source repository on your PC. Check actual local files and runtime configuration when integrating.

| Status | Meaning |
| --- | --- |
| Built / tested | Code created in earlier steps and tests reported passing by you. |
| Built foundation | Backend exists, but customer-facing UI or operational safeguards are still pending. |
| Configured only | A database/settings screen exists; the feature it describes is not yet operational. |
| Planned | Architecture recommendation; not a claim that working code exists. |
| Needs verification | Integration issue or production requirement not proven by automated sandbox tests. |


## Document map

| Area | What you will learn |
| --- | --- |
| 1–3. Product and business | What Socirova sells, the customer roles, subscription rules, completed versus planned scope. |
| 4–7. Platforms and architecture | Laravel services, Filament admin, customer website, React Native app and diagrams. |
| 8–10. Billing and database | Plan lifecycle, SSLCOMMERZ flow, fulfillment, data tables and relationships. |
| 11–14. Code and API | Source file map, implemented endpoints, proposed endpoints and example payloads. |
| 15–18. Future modules and operations | AI, social publishing, testing, deployment, security and roadmap. |


# 1. Product vision and business model


## 1.1 What Socirova is

Socirova is a multi-tenant AI-powered social media management SaaS for creators, small businesses, brands, marketing teams, and agencies. A customer signs in, manages one or more workspaces/brands, creates and schedules content, collaborates with teammates, and pays according to a subscription plan. The operating company uses a separate Super Admin panel to control staff, plans, pricing, entitlements, business rules and payments.


## 1.2 Revenue model

- Subscription tiers (e.g., Starter / Professional / Agency) with monthly and yearly price versions. Tier names and amounts are admin-configurable; no fixed product catalog has been seeded by this handbook.
- Plan features include connected social accounts, brands, team members, monthly scheduled posts, AI text/image credits, storage, and approval workflow.
- Current gateway: SSLCOMMERZ hosted checkout. Only BDT prices in the gateway-defined test range are accepted by the existing checkout service.
- Initial purchases are one-off payments for a monthly or yearly access period. Automatic recurring charging is not implemented.
- Trials can be created by a trusted backend service where the plan permits them; self-serve trial UI and eligibility API are not connected yet.


## 1.3 Primary users

| Persona | Purpose | Portal |
| --- | --- | --- |
| Platform Super Admin | Controls staff, business settings, plans, pricing, risks and commercial operations. | Filament Admin — built |
| Platform staff | Only selected modules, based on role presets and per-user permissions. | Filament Admin — built |
| Workspace owner | Owns billing and workspace administration; initiates payment. | Customer Web / Mobile — planned |
| Workspace member | Uses permitted content/publishing/team features inside assigned workspace. | Customer Web / Mobile — planned |
| Support / finance operator | Reads or manages selected operational data subject to platform policies. | Filament Admin — partly built |


---


# 2. Current implementation status

| Subsystem | What exists today | State |
| --- | --- | --- |
| Laravel application | Laravel 13 API, standardized responses, Sanctum authentication foundation. | Built / tested |
| Multi-tenancy | Workspaces, membership/role foundation, workspace isolation tests. | Built / tested |
| Platform staff | Invite/accept, set password, custom permissions, suspend, audits. | Built / tested |
| Plan catalog | Plans, immutable price versions, entitlements, publication lifecycle. | Built / tested |
| Filament plan UI | Create, details, price actions, feature limits, publish/hide/archive. | Built / tested |
| Business Settings | Six sections, validated writes, caches, change audit and access control. | Built / tested; some consumers planned |
| Subscription records | Workspace subscription periods, trial service, entitlement snapshots and read-only admin screens. | Built foundation |
| SSLCOMMERZ | Checkout initiation, provider verification/IPN, fulfilled payments, held cases, reconciliation. | Built/tested with fakes; sandbox-only |
| Customer Next.js web | Repo scaffold/architecture; complete customer portal not demonstrated. | Planned / not verified |
| React Native mobile | Repo scaffold/architecture; working screens and API integration not demonstrated. | Planned / not verified |
| AI generation & workers | Preferences/limits modeled; generator pipeline, queue and usage ledger not demonstrated. | Planned |
| Social OAuth/publishing/analytics | Settings and product concept; live connectors and scheduler not implemented. | Planned |
| Invoices / renewals / refunds | No complete invoicing or automatic recurring billing module yet. | Planned |

> **Important:** Passing tests demonstrate rules in the tested Laravel environment, not proof of live SSLCOMMERZ settlement, real social-platform connectivity, or production security certification.


# 3. Technology choices and system boundaries

| Layer | Technology | Status / responsibility |
| --- | --- | --- |
| API and domain | Laravel 13, PHP 8.3+ | Existing business services; authorization, workflows, validation. |
| Database | MySQL 8.4 | Tenant, catalog, settings, gateway and fulfillment records. |
| Admin interface | Filament 5 + Livewire | Existing platform staff and SaaS operations portal. |
| Authentication | Laravel Sanctum + Filament sessions | API/customer auth foundation; panel staff sessions. |
| Customer website | Next.js + TypeScript | Planned UI calling Laravel API, not direct MySQL. |
| Mobile application | React Native | Planned authenticated client of same Laravel API. |
| Async jobs | Laravel queues + Redis | Recommended for external API work and scheduling; not yet shown operational. |
| AI generation | Python worker + provider APIs | Planned; text/image settings currently configuration only. |
| Payments | SSLCOMMERZ hosted checkout / IPN | Current gateway integration is sandbox-only. |
| Media | Object storage (e.g., S3/R2) | Recommended for generated and uploaded files; not in current completed media module. |

![Blue/green/purple nodes show implemented foundations; gray nodes show future products.](diagrams/01_system_architecture.png)

Editable sources: [Mermaid](diagrams/01_system_architecture.mmd) · [Graphviz DOT](diagrams/01_system_architecture.dot)


# 4. Repository and code organization

```text
C:\saas-project\
├── apps/
│   ├── api/             Laravel 13 + Filament 5 (implemented)
│   ├── web/             Next.js client (scaffold / planned)
│   └── mobile/          React Native client (scaffold / planned)
├── services/
│   └── ai-worker/       Python worker (planned)
├── packages/            Shared types and UI contracts (planned)
├── infrastructure/      Deployment / queue / observability (planned)
└── docs/                Architecture + API contracts
```


## 4.1 Laravel layering

1. HTTP Controller / Filament Action: authenticate and authorize the actor; validate transport input; call domain service.
2. Data/DTO class: validate typed business input and reject protected or unexpected fields.
3. Domain service: enforce lifecycle rules, use transactions and locks, and coordinate state changes.
4. Eloquent model / migration: data shape, casts, relationships, indexes, constraints.
5. Gateway contract/adapter: call external provider; keep vendor-specific details isolated.
6. Automated tests: assert business rules, tenant isolation, authorization and idempotency.

Controllers must not trust client-submitted prices, workspace ownership, staff flags, payment status, or entitlement grants. The server loads those facts from its own database and verifies them.


# 5. Super Admin portal - business operations

![Actual operational areas plus clearly labeled future admin modules.](diagrams/02_admin_navigation.png)

Editable sources: [Mermaid](diagrams/02_admin_navigation.mmd) · [Graphviz DOT](diagrams/02_admin_navigation.dot)


## 5.1 Modules available now

| Menu | Primary actions | Key authorization |
| --- | --- | --- |
| Admin Staff | Invite staff, set roles/permissions, resend invitations, suspend, inspect audit. | Super Admin only for staff management. |
| Subscription Plans | Create drafts, add/replace prices, set feature limits, publish/hide/archive. | View Plans / Manage Plans gates and PlanPolicy. |
| Business Settings | General, Billing, AI, Social, Notifications, Security; log changed settings. | View Settings / Manage Settings gates. |
| Workspace Subscriptions | Read workspace subscription and entitlement details. | View Subscriptions / policy. |
| Payment Fulfillments | Read applied or held payment outcomes. | View Subscriptions / policy. |


## 5.2 Platform staff are NOT customer workspace members

Platform staff privileges belong to platform_staff. Customer workspace access belongs to workspace_members. A platform Super Admin does not automatically bypass tenant ownership checks on the customer API. This separation is a key security boundary.


# 6. Admin staff, plans and settings - detailed flows


## 6.1 Staff invitation and access changes

![Real invite-based staff provisioning, email verification and permission checks.](diagrams/03_staff_invitation.png)

Editable sources: [Mermaid](diagrams/03_staff_invitation.mmd) · [Graphviz DOT](diagrams/03_staff_invitation.dot)

Staff account creation produces an email invitation with an expiring signed URL. The invited user chooses their own password. In local development, MAIL_MAILER=log writes the message to storage/logs/laravel.log, and a copied URL must decode HTML &amp; to &. A suspend or permission change must be reflected in subsequent authorization checks.


## 6.2 Plan publication lifecycle

![Plan publication service prevents incomplete catalogs from being publicly listed.](diagrams/04_plan_lifecycle.png)

Editable sources: [Mermaid](diagrams/04_plan_lifecycle.mmd) · [Graphviz DOT](diagrams/04_plan_lifecycle.dot)

Draft plans can have entitlements edited. Prices are separately versioned; active price amounts are immutable through the provided model/service path. Publishing requires an active price plus enabled social_accounts.max and scheduled_posts.monthly entitlements. Hidden active plans can be republished; archived plans cannot.


## 6.3 Business Settings and audit

![A no-op save should not produce a change-audit entry.](diagrams/05_business_settings.png)

Editable sources: [Mermaid](diagrams/05_business_settings.mmd) · [Graphviz DOT](diagrams/05_business_settings.dot)

Settings are stored by section, validated through a catalog and DTO, saved transactionally, and cached. Audit entries record before and after values only for actual changes. Payment secrets, social OAuth secrets and AI API keys should stay in environment/secret management, not ordinary settings JSON.


---


# 7. Customer website - planned frontend and backend integration

![The customer web journey is a target design; only the labeled backend foundations exist.](diagrams/06_customer_website.png)

Editable sources: [Mermaid](diagrams/06_customer_website.mmd) · [Graphviz DOT](diagrams/06_customer_website.dot)


## 7.1 Recommended website screens

| Screen / route concept | Main responsibility | Implementation |
| --- | --- | --- |
| / — landing / product | Explain features, show pricing and signup CTA. | Planned Next.js |
| /login, /register | API authentication, email verification and session/token handling. | Planned Next.js |
| /app/workspaces | Create/switch workspaces and show membership. | Planned client; tenancy backend built |
| /app/billing/plans | List published plans and currently active price versions. | Planned endpoint/UI; catalog built |
| /app/billing/checkout | Collect payer contact; owner sends price ID; redirect to checkout_url. | Planned UI; backend endpoint built |
| /app/billing/status | Poll authoritative workspace subscription/payment status. | Planned customer billing API |
| /app/accounts | Connect social accounts through official OAuth. | Planned |
| /app/content, /app/calendar | Create draft, AI generation, approval and scheduling. | Planned |
| /app/analytics | Per-brand and per-platform metrics. | Planned |
| /app/team, /app/settings | Roles, invitations and workspace preferences. | Planned |


## 7.2 Customer onboarding example

1. Customer visits Socirova and signs up.
2. Customer creates a workspace, or joins one after accepting a workspace invitation.
3. Workspace owner chooses a published subscription plan and interval.
4. If eligible, an authorized trial flow calls WorkspaceSubscriptionService::startTrial; otherwise, the owner starts SSLCOMMERZ checkout.
5. After server-side payment verification and fulfillment, customer app reads active subscription status.
6. The customer connects social accounts, adds brands/members and begins creating content when those product modules exist.

> **Important:** The current workspace checkout controller authorizes the workspace OWNER. A billing-manager role is not supported by that controller yet, even if a future workspace role UI displays one.


# 8. Mobile application - planned frontend flow

![React Native will share the same Laravel API and workspace billing rules as Next.js.](diagrams/07_mobile_application.png)

Editable sources: [Mermaid](diagrams/07_mobile_application.mmd) · [Graphviz DOT](diagrams/07_mobile_application.dot)


## 8.1 Proposed bottom navigation

| Tab | Screen content | Backend dependency |
| --- | --- | --- |
| Home | Scheduled posts, drafts, credits, alerts. | Workspace dashboard/read APIs; planned |
| Create | Text/image generation and manual post editor. | AI generation + media endpoints; planned |
| Calendar | Upcoming posts, statuses and approval queue. | Scheduling APIs and worker; planned |
| Accounts | Connected networks and token-health alerts. | OAuth connections; planned |
| Profile / Billing | Workspace selection, teammates, subscription status and invoices. | Tenant/billing reads planned; payment initiation backend exists |

Mobile payment should open the gateway URL through a secure browser flow. On return, the app must query Laravel for authoritative payment/subscription state; it must never unlock access because a browser URL says success.


# 9. Billing and entitlements - actual business rules


## 9.1 Plan, price and entitlement distinction

| Entity | What it means | Mutation rule |
| --- | --- | --- |
| Plan | Commercial product such as Professional. | Draft → Active public/hidden → Archived. |
| Plan price | Specific selling price, currency and monthly/yearly interval. | Published amount retained; new price version replaces active sales version. |
| Plan entitlement | Feature configuration, e.g., 5 social accounts, 300 posts. | Editable via service while plan is draft. |
| Workspace subscription | A workspace-owned access period with accepted plan/price snapshot. | Created by trial service or verified payment fulfillment. |
| Subscription entitlement | Feature snapshot attached to a specific subscription. | Historical snapshot retained when plan catalog changes. |


## 9.2 Billing interval and currency

- The SSLCOMMERZ checkout service currently accepts only BDT and a server-configured amount range of BDT 10.00–500,000.00.
- USD/SGD/MYR/AUD may remain in the plan catalog, but the current SSLCOMMERZ checkout refuses them without a separate FX verification and merchant-capability design.
- A verified monthly purchase creates a paid term ending one calendar month later; a yearly purchase ends one calendar year later. No automatic recurring charge is created.
- The first payment integration is sandbox-only. Do not enable live billing until payment settlement, refund/chargeback, security and merchant operations are reviewed.


## 9.3 Trial and entitlement lookups

![Current allowance service returns feature configuration, NOT remaining usage.](diagrams/10_trial_entitlements.png)

Editable sources: [Mermaid](diagrams/10_trial_entitlements.mmd) · [Graphviz DOT](diagrams/10_trial_entitlements.dot)

> **Important:** The entitlement reader does not track consumed AI credits, published posts, storage bytes or social account counts. The usage ledger and atomic limit enforcement are future work.


# 10. SSLCOMMERZ checkout, IPN and fulfillment


## 10.1 Starting checkout

![Backend checkout exists; self-service web/mobile checkout screens are still planned.](diagrams/08_checkout.png)

Editable sources: [Mermaid](diagrams/08_checkout.mmd) · [Graphviz DOT](diagrams/08_checkout.dot)


## 10.2 After the customer pays

![Payment verification and fulfillment are separate. A success redirect alone cannot grant access.](diagrams/09_ipn_fulfillment.png)

Editable sources: [Mermaid](diagrams/09_ipn_fulfillment.mmd) · [Graphviz DOT](diagrams/09_ipn_fulfillment.dot)


## 10.3 Payment status and failure handling

| Payment / fulfillment outcome | System action | Admin / customer meaning |
| --- | --- | --- |
| pending / redirect_ready | Payment attempt exists; no subscription. | Waiting for gateway completion. |
| session_failed | Session creation failed; no charge assumed. | Customer may retry safely. |
| verified, low risk | Store provider evidence, then attempt fulfillment. | Eligible for subscription creation. |
| risky / rejected | Do not grant access. | Review or reject, depending evidence. |
| applied fulfillment | Subscription and entitlement snapshot created. | Workspace can access within paid period. |
| held fulfillment | No paid access; reason saved. | Operator must investigate/refund/resolve. |
| duplicate callback | Return same outcome; no duplicate grant. | Idempotency preserved. |

The reconciliation Artisan command billing:sslcommerz:reconcile-verified --limit=100 reprocesses already verified but unfulfilled payments. It never contacts the customer to charge again and never treats an unverified payment as paid.


## 10.4 Known exceptions to handle in the next billing stage

- Current active paid subscription + another payment: hold for review, do not auto-renew or create overlapping active subscriptions.
- Workspace inactive, inconsistent agreed price, invalid billing interval, or missing essential entitlements: create held fulfillment.
- Trial-to-paid conversion: close the trial immediately and start a new paid period, preserving trial history.
- Refund, chargeback, failed settlement, renewal reminder, invoice and operator case resolution are NOT yet implemented.


---


# 11. Database relationship map

![Verified table names from the delivered migration/code packages; relationship edges are conceptual.](diagrams/13_data_relationships.png)

Editable sources: [Mermaid](diagrams/13_data_relationships.mmd) · [Graphviz DOT](diagrams/13_data_relationships.dot)


## 11.1 Main data tables

| Group | Tables | Why they exist |
| --- | --- | --- |
| Identity & tenancy | users, workspaces, workspace_members | Who owns which workspace; members stay isolated. |
| Platform administration | platform_staff, platform_staff_invitations, platform_staff_audit_logs | Admin roles, custom module permissions, signed invitations and changes. |
| Commercial catalog | plans, plan_prices, plan_entitlements | Published offerings, price versions and configurable feature limits. |
| Workspace billing | workspace_subscriptions, workspace_subscription_entitlements | Current/historical access periods and purchased entitlements. |
| SSLCOMMERZ | billing_sslcommerz_payments, billing_sslcommerz_callbacks, billing_sslcommerz_fulfillments | Attempts, verification evidence and one-time fulfillment ledger. |
| Platform settings | platform_settings, platform_setting_audits | Configuration sections and before/after change history. |


## 11.2 Critical foreign keys and constraints

- workspaces.owner_id → users.id; workspace_members has a unique (workspace_id, user_id) relationship.
- plan_prices.plan_id → plans.id; plan_entitlements unique (plan_id, feature_key).
- workspace_subscriptions references workspace_id, plan_id, plan_price_id; subscription entitlements unique per (workspace_subscription_id, feature_key).
- billing_sslcommerz_payments.tran_id is unique and links to workspace_id, plan_price_id and initiated_by.
- billing_sslcommerz_fulfillments.payment_id is unique, ensuring one fulfillment decision per payment attempt.
- Explicit short FK names are used on long table names due to MySQL’s 64-character identifier limit.


## 11.3 Useful SQL inspection commands (read-only)

```text
SHOW TABLES LIKE 'billing_%';
SELECT id, code, status, is_public FROM plans ORDER BY id DESC;
SELECT workspace_id, status, current_period_ends_at
FROM workspace_subscriptions ORDER BY id DESC LIMIT 20;
SELECT payment_id, status, reason, workspace_subscription_id
FROM billing_sslcommerz_fulfillments ORDER BY id DESC LIMIT 20;
```


# 12. Laravel backend code map - actual file paths

| File / class | Responsibility |
| --- | --- |
| app/Domain/Tenancy/Services/WorkspaceProvisioningService.php | Workspace creation and initial membership (previously implemented). |
| app/Domain/Administration/Services/PlatformAccessService.php | Checks active verified platform staff, role presets and explicit permissions. |
| app/Domain/Administration/Services/PlatformStaffManagementService.php | Create/invite/edit/suspend staff and record staff audits. |
| app/Domain/Billing/Data/CreatePlanData.php | Validate draft-plan creation input. |
| app/Domain/Billing/Services/PlanCatalogService.php | Create draft plan and disabled entitlement rows. |
| app/Domain/Billing/Services/PlanPriceCatalogService.php | Draft/activate/replace immutable price versions. |
| app/Domain/Billing/Services/PlanEntitlementService.php | Atomic draft entitlement changes. |
| app/Domain/Billing/Services/PlanLifecycleService.php | Validate publish, hide and archive transitions. |
| app/Domain/Billing/Services/WorkspaceSubscriptionService.php | Start eligible workspace trial and snapshot features. |
| app/Domain/Billing/Services/WorkspaceEntitlementService.php | Read current configured feature allowance. |
| app/Domain/Billing/SslCommerz/Services/SslCommerzCheckoutService.php | Authorize owner, load price, create attempt and gateway session. |
| app/Domain/Billing/SslCommerz/Services/SslCommerzVerificationService.php | Validate provider transaction and store callback result. |
| app/Domain/Billing/SslCommerz/Services/SslCommerzSubscriptionActivationService.php | Fulfill verified low-risk payment once or hold. |
| app/Domain/Settings/Services/PlatformSettingsService.php | Save section settings transactionally, audit changes, invalidate cache. |


## 12.1 Filament and API entry points

| Location | User action |
| --- | --- |
| app/Filament/Resources/Plans/PlanResource.php | Plans list, form, infolist and navigation. |
| app/Filament/Resources/Plans/Pages/ViewPlan.php | Plan details + pricing actions. |
| app/Filament/Resources/Plans/Actions/ManagePlanFeaturesAction.php | Modal feature-limit editor calling service. |
| app/Filament/Resources/Plans/Actions/PlanLifecycleActions.php | Publish / hide / archive with permission checks. |
| app/Filament/Resources/PlatformStaff/... | Invite and edit platform staff. |
| app/Filament/Pages/BusinessSettings.php | Six-tab settings page. |
| app/Filament/Resources/WorkspaceSubscriptions/... | Read-only workspace subscription management. |
| app/Filament/Resources/BillingFulfillments/... | Read-only payment outcome view. |
| app/Http/Controllers/Api/V1/Billing/SslCommerzCheckoutController.php | HTTP checkout endpoint; owner validation. |
| app/Http/Controllers/Api/V1/Billing/SslCommerzCallbackController.php | IPN/success/fail/cancel endpoints; verified activation. |
| app/Console/Commands/ReconcileVerifiedSslCommerzPayments.php | Recover verified payments without fulfillment ledger entry. |


## 12.2 How to follow code execution

```text
HTTP request / Filament action
  -> auth:sanctum OR Filament session
  -> Laravel policy / Gate
  -> DTO validation / request validation
  -> Domain service (transaction + locks)
  -> Models / MySQL records
  -> Gateway adapter (if external call)
  -> JSON response, notification or redirect
  -> Automated feature/integration test
```


# 13. API contracts - actual vs proposed


## 13.1 Known existing API endpoints

| Method | Path | Status / purpose |
| --- | --- | --- |
| GET | /api/v1/health | Implemented health check. |
| GET | /api/v1/workspaces | Workspace list; Sanctum auth foundation. |
| GET | /api/v1/workspaces/{workspace} | Workspace details subject to tenant access. |
| POST | /api/v1/workspaces/{workspacePublicId}/billing/sslcommerz/checkout | Implemented, auth:sanctum; workspace owner only. |
| POST | /api/v1/billing/sslcommerz/ipn | Public gateway callback, independently validated. |
| GET/POST | /api/v1/billing/sslcommerz/success | Provider success return, server validation required. |
| GET/POST | /api/v1/billing/sslcommerz/fail | Failed browser return; not proof of payment. |
| GET/POST | /api/v1/billing/sslcommerz/cancel | Canceled browser return; not proof of payment. |
| GET/POST | /platform/staff-invitations/{token} | Signed staff activation link, outside /api. |

Some workspace route naming and exact response wrappers should be confirmed against the local route list; the payment routes above are grounded in the shared route patches and tests.


## 13.2 Current checkout request / response example

```text
POST /api/v1/workspaces/{workspacePublicId}/billing/sslcommerz/checkout
Authorization: Bearer <Sanctum token>
Content-Type: application/json

{
  "plan_price_id": 17,
  "name": "Example Customer",
  "email": "customer@example.test",
  "phone": "01000000000",
  "address": "Example address",
  "city": "Dhaka",
  "postcode": "1200",
  "country": "Bangladesh"
}

201 Created (illustrative IDs)
{
  "transaction_id": "SC<generated ULID>",
  "checkout_url": "https://sandbox.sslcommerz.com/...",
  "status": "redirect_ready"
}
```

The customer sends plan_price_id and contact details; it must never send or control total_amount, transaction validation status, fulfillment state, workspace ownership or granted entitlements.


## 13.3 Proposed future endpoints — NOT implemented

| Module | Endpoint concept | Purpose |
| --- | --- | --- |
| Public catalog | GET /api/v1/billing/plans | Published plans and currently sellable prices. |
| Customer billing | GET /api/v1/workspaces/{id}/billing/subscription | Current plan, period and payment status. |
| Customer billing | GET /api/v1/workspaces/{id}/billing/payments | Payment history, masked provider references. |
| Trial onboarding | POST /api/v1/workspaces/{id}/billing/trial | Authorize and start first eligible trial. |
| Workspace team | POST /api/v1/workspaces/{id}/invitations | Invite teammate under workspace role limits. |
| Social OAuth | GET/POST /api/v1/workspaces/{id}/social-accounts/... | Connect/disconnect official provider accounts. |
| Content | POST /api/v1/workspaces/{id}/content | Create content drafts. |
| AI jobs | POST /api/v1/workspaces/{id}/ai/generations | Request generation; reserve/charge usage. |
| Scheduling | POST /api/v1/workspaces/{id}/scheduled-posts | Schedule approved posts. |
| Analytics | GET /api/v1/workspaces/{id}/analytics | Metrics with tenant authorization. |

> **Important:** Proposed routes are design suggestions. Do not build a Next.js/mobile integration assuming they exist yet. OpenAPI contracts should be finalized before frontend implementation.


# 14. Platform permissions and tenant security


## 14.1 Two authorization systems

| Check | Platform Admin | Customer Workspace |
| --- | --- | --- |
| Identity | User with active/verified platform_staff row | Authenticated user + workspace membership/owner |
| Scope | Application operations, plans, staff, settings | Only explicitly authorized workspace data |
| Permissions | platform.view_plans, platform.manage_plans etc. | Workspace owner/member role + policies (future granular permissions) |
| Enforcement | FilamentUser, Gates, policies and action callbacks | Sanctum auth + workspace scoping + policies |
| Revocation | Suspend/demote platform staff; re-check access | Remove workspace member / suspend workspace |


## 14.2 Security requirements before production

- Require MFA for platform administrators and consider sensitive-action reauthentication.
- Never trust frontend success URLs, price numbers or feature-limit payloads to grant subscriptions.
- Keep provider secrets in server-side secrets/environment; never return them from API or Filament configuration.
- Require CSRF protection for browser sessions and signed/verified IPN validation for provider callbacks.
- Apply tenant scoping on every resource query, export and background job; audit admin access changes.
- Use rate limits, idempotency and replay protection on checkout, callbacks, AI requests and scheduled jobs.
- Preserve financial records and provider IDs; reconcile SSLCOMMERZ settlement, refunds and chargebacks.
- The existing SSLCOMMERZ validation checks store_id only when present: tighten this after confirming merchant response schema before going live.
- Set secure HTTPS callback/public URLs and a monitored mail provider rather than local MAIL_MAILER=log.


# 15. AI module - future business and technical flow

![Proposed AI architecture; settings and entitlement fields exist but generation is not yet implemented.](diagrams/11_ai_content_pipeline.png)

Editable sources: [Mermaid](diagrams/11_ai_content_pipeline.mmd) · [Graphviz DOT](diagrams/11_ai_content_pipeline.dot)


## 15.1 Main AI capabilities planned

- Generate captions and post variants for different social networks.
- Generate image briefs/creative assets and allow manual editing.
- Build brand voice profiles, tone preferences and campaign calendars.
- Create approval-required drafts for teams and agencies.
- Maintain atomic credits ledger, daily spending caps, retry policies and content safety review.


## 15.2 Suggested data modules

Proposed tables: brands, content_items, content_revisions, ai_generation_jobs, ai_usage_ledger, media_assets, content_approvals, and publishing_jobs. These do NOT currently exist in the delivered billing packages. Their schemas should be designed only after API contracts and user stories are agreed.


# 16. Social integrations, scheduling and analytics - future

![Proposed OAuth, scheduler, publisher and analytics pipeline.](diagrams/12_social_publishing.png)

Editable sources: [Mermaid](diagrams/12_social_publishing.mmd) · [Graphviz DOT](diagrams/12_social_publishing.dot)


## 16.1 Supported networks in configuration

The Business Settings catalog enumerates Facebook, Instagram, LinkedIn, X, Pinterest, TikTok and YouTube. Listing a network in settings does NOT connect to its API or confer publishing permissions. Each network needs an approved integration, supported account type, OAuth token lifecycle, API rate-limit handling, and media-format validation.


## 16.2 Publishing state machine - proposed

```text
draft -> in_review -> approved -> scheduled -> publishing
                                              |           |
                                              v           v
                                           canceled    published
                                                       or failed -> retry
```

The future scheduler must use workspace timezones, UTC execution timestamps, unique job claims, per-network constraints, retry backoff, dead-letter queues and detailed provider error logs. Analytics must pull only account-owned data and respect provider retention/rate limits.


# 17. Quality assurance and test approach


## 17.1 Verified developer workflow

```text
cd C:\saas-project\apps\api

# ALWAYS confirm testing points to the separate database first:
php artisan test tests/Feature/Environment/TestingDatabaseTest.php

# Then run domain tests:
php artisan test tests/Feature/Billing/
php artisan test tests/Feature/Administration/
php artisan test tests/Feature/Settings/
php artisan test --filter=WorkspaceIsolationTest

# Inspect routes (non-destructive):
php artisan route:list --path=sslcommerz -v
php artisan route:list --path=admin

# Inspect migrations (non-destructive):
php artisan migrate:status
```

> **Important:** Never use migrate:fresh or RefreshDatabase tests on the main social_ai_saas database. Tests must run on social_ai_saas_test. Automated gateway tests use fake adapters; live sandbox behavior still needs separate acceptance tests.


## 17.2 Test categories to continue adding

| Test suite | Required coverage |
| --- | --- |
| Tenancy | Cross-workspace reads/writes/exports denied and background jobs scoped. |
| Platform authorization | Suspension, role change, view/manage overrides, forbidden actions and routes. |
| Catalog lifecycle | Price version immutability, duplicate active prices, entitlements, publish constraints. |
| Gateway verification | Tampered amount, different tran_id, duplicate IPN, high risk, missing store id, provider outage. |
| Payment fulfillment | One ledger entry per payment, trial conversion, active-paid conflict holds, reconciliation. |
| Frontend e2e (future) | Signup, workspace ownership, checkout redirect, post-payment status and content flow. |
| Ops (future) | Queue restarts, scheduler overlap, emails, monitoring and recovery drills. |


# 18. Deployment, environments and operational readiness


## 18.1 Environment matrix

| Environment | Database / payment | Expected controls |
| --- | --- | --- |
| Local Windows / Laragon | social_ai_saas, fake/sandbox gateway | MAIL_MAILER=log or local mail catcher; tunnel for IPN. |
| Automated test | social_ai_saas_test, fake gateway | No real charges, separate MySQL, transactional reset. |
| Staging / UAT (planned) | Separate DB, SSLCOMMERZ sandbox | Public HTTPS callback, actual merchant sandbox validation. |
| Production (future) | Production MySQL, live merchant after review | Secrets, MFA, monitoring, backups, financial reconciliation, audit. |


## 18.2 Suggested deploy topology

Next.js public website and Laravel API can be deployed behind HTTPS ingress/load balancing, with MySQL and Redis isolated on private networking. Laravel queue workers/scheduler run as managed services, and the Python AI worker uses restricted service credentials. Use centralized logs, database backups, restore drills, queue failure alerts, and storage lifecycle management. These are architecture recommendations, not a claim of existing deployment.


## 18.3 Launch-critical gaps

| Gap | Why it matters | Priority |
| --- | --- | --- |
| Live merchant and settlement validation | Sandbox tests cannot demonstrate real money settlement, refund or dispute handling. | P0 |
| Renewals / invoices / refunds | One-off paid terms expire; customer needs compliant ongoing billing UX. | P0 |
| Customer portal and billing reads | Customer needs to see authoritative subscription and payment state. | P0 |
| Quota enforcement and usage ledger | Configured limits currently do not equal remaining credits. | P0 |
| Admin MFA and production email | Staff and account recovery must be hardened. | P0 |
| BDT business settings consistency | Price catalog supports BDT but SettingsCatalog default_currency list may not yet include BDT. | P1 |
| Risk/held payment operations | Admin needs resolution/refund workflow and alerts. | P1 |
| AI and social connectors | Core customer value proposition is not yet operational. | P0 product milestone |
| Monitoring, backups and secure storage | Needed for reliable production operation. | P0 |


# 19. Forward roadmap - practical build order

| Phase | Deliverable | Definition of done |
| --- | --- | --- |
| 4.7.4 - next | Renewals, invoices, payment history, refund/held-resolution tools. | Verified renewal workflow, invoice records, staff/customer visibility, tests. |
| 4.7.5 | Customer billing APIs and Next.js checkout/status screens. | Customer buys test plan end-to-end without manually editing DB. |
| 4.7.6 | Workspace billing and entitlement enforcement, usage ledger. | All requests enforce atomic quotas and workspace isolation. |
| 5.1 | Next.js customer auth, workspace dashboard and team UI. | User onboarding and workspace switching tested. |
| 5.2 | React Native shell, auth, workspace and billing status. | Mobile uses same API policies; secure session handling. |
| 6.1 | Brand/content data and editor. | Drafts/revisions/approvals supported across web/mobile. |
| 6.2 | AI job service, provider adapters, credit ledger and worker. | Generation credits recorded accurately; retries safe. |
| 7.1 | Social OAuth and connected accounts. | Official tokens encrypted and refreshed; account ownership proven. |
| 7.2 | Scheduling/publishing workers + media validation. | No duplicate posts; failed jobs recover and alert. |
| 8.1 | Analytics, dashboard KPIs, reporting and metering. | Real metrics from actual subscriptions and publishing jobs. |
| 9.1 | Production hardening and live SSLCOMMERZ go-live review. | Security, financial reconciliation, monitoring and load UAT approved. |


# 20. Quick glossary

| Term | Meaning |
| --- | --- |
| Tenant / Workspace | Customer-controlled account boundary for plans, users, content and payment. |
| Platform staff | Employee/operator allowed into the SaaS Super Admin portal. |
| Entitlement | Feature included in a subscription, e.g., five connected accounts. |
| Usage ledger | Future transactional record of how much a metered feature has been consumed. |
| Plan price version | Immutable historical price record; price updates create a new version. |
| IPN | Instant Payment Notification sent by SSLCOMMERZ to your backend. |
| Payment validation | Server-to-server verification that a provider transaction actually occurred. |
| Fulfillment | Converting a verified low-risk payment into one subscription/entitlement grant. |
| Held payment | Verified payment not automatically applied due to an eligibility conflict. |
| Idempotency | Repeating the same request/event does not create duplicate effects. |
| DTO | Typed validated data passed to a domain service. |
| RBAC | Role-based access control; role presets supplemented by explicit permissions. |


# 21. Source reference and limitations

This handbook was assembled from the earlier implementation steps and these locally available package snapshots:

- saas_admin_staff_permissions_filament5.zip
- saas_platform_business_settings_filament5_complete.zip
- saas_workspace_subscriptions_4_7_1_mysql_fk_fixed.zip
- saas_sslcommerz_billing_4_7_2.zip
- saas_sslcommerz_activation_4_7_3.zip
- Earlier manually provided and tested Laravel plan catalog, Filament plan UI, tenancy and auth code described in this conversation.

The exact current files on your Windows PC may include further changes made during troubleshooting; always compare package snapshots to your git repository before implementation. The diagrams show business logic and technical dependencies, not a guaranteed line-by-line representation of a private repository. No live payment, social API, or mobile build was inspected for this document.

> **Important:** Recommended governance: update this document at each major milestone, keep API contracts in version control, add release notes, and label every diagram BUILT vs PLANNED to avoid integration assumptions.
