// Marketing-site pricing tiers.
//
// PLACEHOLDER — confirm before launch. The $19 / $49 / $99 monthly prices
// below are the blueprint proposals only; no prices have been confirmed.
// Tier NAMES (Starter / Growth / Agency) and the feature list come from the
// plan entitlements in the master documentation (§1.2): connected social
// accounts, brands, team members, monthly scheduled posts, AI text/image
// credits, storage, and approval workflow. The numbers per tier are
// illustrative placeholders, not confirmed entitlements — the live plan
// catalog served by the Laravel API is the source of truth for what a
// customer actually buys. Do not present these prices as final anywhere.
//
// The billing portal (/app/billing/plans) never reads this file; it always
// fetches live prices from the API.
export interface PricingTier {
  name: string;
  /** Placeholder monthly price in USD. Null means "price to be confirmed". */
  priceUsd: number | null;
  blurb: string;
  features: string[];
  cta: string;
  featured?: boolean;
}

export const PRICING_TIERS: PricingTier[] = [
  {
    name: "Starter",
    priceUsd: 19,
    blurb: "For creators getting their first channels organised.",
    features: [
      "3 connected social accounts",
      "1 brand / workspace",
      "1 team member",
      "50 scheduled posts per month",
      "20 AI text credits per month",
      "1 GB storage",
    ],
    cta: "Start with Starter",
  },
  {
    name: "Growth",
    priceUsd: 49,
    blurb: "For small businesses posting every day, with a teammate or two.",
    features: [
      "10 connected social accounts",
      "3 brands / workspaces",
      "5 team members",
      "200 scheduled posts per month",
      "100 AI text and image credits per month",
      "10 GB storage",
      "Approval workflow",
    ],
    cta: "Start with Growth",
    featured: true,
  },
  {
    name: "Agency",
    priceUsd: 99,
    blurb: "For teams and agencies managing many brands at once.",
    features: [
      "30 connected social accounts",
      "10 brands / workspaces",
      "15 team members",
      "1,000 scheduled posts per month",
      "500 AI text and image credits per month",
      "50 GB storage",
      "Approval workflow",
    ],
    cta: "Start with Agency",
  },
];

/** One free trial per workspace, ever — see the billing API / trial rules. */
export const TRIAL_NOTE =
  "Every workspace gets one free trial. After the trial ends, pick a plan to keep posting.";
