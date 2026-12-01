import type { PricingTier } from "@/lib/pricing";
import CtaButton from "./CtaButton";

export default function PricingCard({ tier }: { tier: PricingTier }) {
  return (
    <article
      aria-label={`${tier.name} plan`}
      className={`flex flex-col rounded-[24px] p-7 ${
        tier.featured
          ? "bg-plum-dark text-white shadow-xl shadow-plum/20"
          : "bg-white text-plum shadow-sm"
      }`}
    >
      {tier.featured ? (
        <p className="mb-4 inline-flex w-fit rounded-full bg-lavender px-3 py-1 text-xs font-bold text-plum-dark">
          Most popular
        </p>
      ) : null}
      <h3 className="text-xl font-extrabold">{tier.name}</h3>
      <p className="mt-3">
        {tier.priceUsd !== null ? (
          <>
            <span className="text-4xl font-extrabold tracking-tight">
              ${tier.priceUsd}
            </span>
            <span className={tier.featured ? "text-white/70" : "text-plum-mid"}>
              {" "}
              / month
            </span>
          </>
        ) : (
          "Price to be confirmed"
        )}
      </p>
      <p
        className={`mt-2 text-xs font-medium ${tier.featured ? "text-white/60" : "text-plum-mid/80"}`}
      >
        Prices shown are placeholders — to be confirmed before launch.
      </p>
      <p className={`mt-3 text-sm leading-relaxed ${tier.featured ? "text-white/85" : "text-plum-mid"}`}>
        {tier.blurb}
      </p>
      <ul className="mt-5 flex-1 space-y-2.5 text-sm font-medium">
        {tier.features.map((feature) => (
          <li key={feature} className="flex gap-2.5">
            <span
              aria-hidden="true"
              className={`mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-xs font-bold ${
                tier.featured ? "bg-lavender text-plum-dark" : "bg-mint text-plum-dark"
              }`}
            >
              ✓
            </span>
            {feature}
          </li>
        ))}
      </ul>
      <div className="mt-7">
        <CtaButton href="/register">{tier.cta}</CtaButton>
      </div>
    </article>
  );
}
