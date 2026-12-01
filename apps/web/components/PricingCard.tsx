import type { PricingTier } from "@/lib/pricing";
import CtaButton from "./CtaButton";

export default function PricingCard({ tier }: { tier: PricingTier }) {
  return (
    <article
      className={tier.featured ? "card pricing-card featured" : "card pricing-card"}
      aria-label={`${tier.name} plan`}
    >
      {tier.featured ? <p className="pricing-badge">Most popular</p> : null}
      <h3>{tier.name}</h3>
      <p className="pricing-price">
        {tier.priceUsd !== null ? (
          <>
            <span className="pricing-amount">${tier.priceUsd}</span>
            <span className="muted"> / month</span>
          </>
        ) : (
          "Price to be confirmed"
        )}
      </p>
      <p className="muted">Prices shown are placeholders — to be confirmed before launch.</p>
      <p>{tier.blurb}</p>
      <ul className="feature-list">
        {tier.features.map((feature) => (
          <li key={feature}>{feature}</li>
        ))}
      </ul>
      <CtaButton href="/register">{tier.cta}</CtaButton>
    </article>
  );
}
