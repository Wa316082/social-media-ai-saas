export default function SectionHeading({
  eyebrow,
  title,
  intro,
  level = 2,
  align = "left",
}: {
  eyebrow?: string;
  title: string;
  intro?: string;
  level?: 2 | 3;
  align?: "left" | "center";
}) {
  const Heading = level === 3 ? "h3" : "h2";
  const alignCls = align === "center" ? "text-center mx-auto" : "";
  return (
    <div className={`max-w-2xl ${alignCls}`}>
      {eyebrow ? (
        <p className="inline-block rounded-full bg-lilac-deep/70 px-4 py-1.5 text-xs font-bold tracking-wide text-plum-dark uppercase">
          {eyebrow}
        </p>
      ) : null}
      <Heading className="mt-4 text-3xl leading-[1.1] font-extrabold tracking-tight text-plum-dark sm:text-4xl">
        {title}
      </Heading>
      {intro ? (
        <p className="mt-3 text-base leading-relaxed font-medium text-plum-mid">
          {intro}
        </p>
      ) : null}
    </div>
  );
}
