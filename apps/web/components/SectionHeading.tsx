export default function SectionHeading({
  eyebrow,
  title,
  intro,
  level = 2,
}: {
  eyebrow?: string;
  title: string;
  intro?: string;
  level?: 2 | 3;
}) {
  const Heading = level === 3 ? "h3" : "h2";
  return (
    <div className="section-heading">
      {eyebrow ? <p className="eyebrow">{eyebrow}</p> : null}
      <Heading>{title}</Heading>
      {intro ? <p className="section-intro">{intro}</p> : null}
    </div>
  );
}
