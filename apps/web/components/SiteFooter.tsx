import Link from "next/link";

export default function SiteFooter() {
  return (
    <footer className="site-footer">
      <div className="footer-inner">
        <div>
          <p className="footer-brand">Socirova</p>
          <p>Create. Schedule. Grow.</p>
          <p className="muted-light">
            AI-powered social media management for creators, small businesses,
            brands, teams, and agencies.
          </p>
        </div>
        <nav aria-label="Footer">
          <p className="footer-heading">Product</p>
          <ul className="footer-links">
            <li>
              <Link href="/features">Features</Link>
            </li>
            <li>
              <Link href="/pricing">Pricing</Link>
            </li>
            <li>
              <Link href="/about">About</Link>
            </li>
          </ul>
        </nav>
        <nav aria-label="Support and legal">
          <p className="footer-heading">Support &amp; legal</p>
          <ul className="footer-links">
            <li>
              <Link href="/contact">Contact</Link>
            </li>
            <li>
              <Link href="/privacy">Privacy</Link>
            </li>
            <li>
              <Link href="/terms">Terms</Link>
            </li>
            <li>
              <Link href="/login">Log in</Link>
            </li>
            <li>
              <Link href="/app/billing/plans">Billing portal</Link>
            </li>
          </ul>
        </nav>
      </div>
      <div className="footer-bottom">
        <p>
          Payments are processed by SSLCOMMERZ (sandbox) and verified
          server-side by the API before any subscription is granted — a
          redirect back from the payment page is never proof of payment on
          its own.
        </p>
        <p>© 2026 Socirova. All rights reserved.</p>
      </div>
    </footer>
  );
}
