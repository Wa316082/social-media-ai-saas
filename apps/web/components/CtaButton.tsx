import Link from "next/link";

export default function CtaButton({
  href,
  children,
  variant = "primary",
}: {
  href: string;
  children: React.ReactNode;
  variant?: "primary" | "secondary";
}) {
  return (
    <Link
      href={href}
      className={variant === "secondary" ? "button button-secondary" : "button"}
    >
      {children}
    </Link>
  );
}
