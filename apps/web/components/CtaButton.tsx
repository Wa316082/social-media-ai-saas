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
  if (variant === "secondary") {
    return (
      <Link
        href={href}
        className="inline-flex min-h-11 items-center justify-center gap-2 rounded-full border border-plum/25 bg-white/40 px-6 py-3 text-sm font-bold text-plum transition hover:border-plum hover:bg-white"
      >
        {children}
      </Link>
    );
  }
  return (
    <Link
      href={href}
      className="group inline-flex min-h-11 items-center justify-center gap-3 rounded-full bg-plum-dark py-2 pr-2 pl-6 text-sm font-bold text-white shadow-sm transition hover:bg-plum"
    >
      {children}
      <span
        aria-hidden="true"
        className="flex h-8 w-8 items-center justify-center rounded-full bg-lilac text-plum-dark transition group-hover:bg-white"
      >
        →
      </span>
    </Link>
  );
}
