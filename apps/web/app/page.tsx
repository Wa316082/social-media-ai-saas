import Link from "next/link";

export default function Home() {
  return (
    <>
      <h1>Socirova</h1>
      <p>
        AI-powered social media management. Choose a plan, pay securely with
        SSLCOMMERZ, and manage your subscription here.
      </p>
      <p>
        <Link href="/login" className="button">
          Log in
        </Link>{" "}
        <Link href="/app/billing/plans" className="button button-secondary">
          View plans
        </Link>
      </p>
      <p className="muted">
        New here? <Link href="/register">Create an account</Link> first, then
        log in. Payments are only confirmed after the API verifies them
        server-side — a redirect back from the payment page is never proof of
        payment on its own.
      </p>
    </>
  );
}
