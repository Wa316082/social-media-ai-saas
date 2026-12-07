"use client";

import { useState } from "react";

const TOPICS = ["General question", "Billing", "Trial or plan", "Feature request", "Something else"];

const inputCls =
  "mt-1.5 w-full rounded-2xl border border-purple/30 bg-white px-4 py-3 text-sm font-medium text-plum outline-none placeholder:text-plum-mid/50 focus:border-purple focus:ring-2 focus:ring-lavender";
const labelCls = "block text-sm font-bold text-plum-dark";

export default function ContactForm() {
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [topic, setTopic] = useState(TOPICS[0]);
  const [message, setMessage] = useState("");
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [sent, setSent] = useState(false);
  const [sending, setSending] = useState(false);
  const [serverError, setServerError] = useState<string | null>(null);

  async function onSubmit(e: React.FormEvent) {
    e.preventDefault();
    const next: Record<string, string> = {};
    if (name.trim().length < 2) next.name = "Please enter your name.";
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim()))
      next.email = "Please enter a valid email address.";
    if (message.trim().length < 10)
      next.message = "Please tell us a little more (at least 10 characters).";
    setErrors(next);
    if (Object.keys(next).length > 0) return;
    setServerError(null);
    setSending(true);
    try {
      const res = await fetch("/api/contact", {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          name: name.trim(), email: email.trim(),
          topic, message: message.trim(), website: "",
        }),
      });
      if (!res.ok) {
        setServerError("We couldn't send your message. Please try again.");
        return;
      }
      setSent(true);
    } catch {
      setServerError("Network error. Please try again.");
    } finally {
      setSending(false);
    }
  }

  if (sent) {
    return (
      <div className="rounded-[24px] bg-mint/70 p-6" role="status">
        <p className="font-bold text-plum-dark">
          Thanks, {name.trim()} — your message was received.
        </p>
        <p className="mt-2 text-sm leading-relaxed font-medium text-plum-mid">
          We will get back to you at {email.trim()} as soon as we can.
          Your message was saved successfully.
        </p>
      </div>
    );
  }

  return (
    <form onSubmit={onSubmit} noValidate className="space-y-5">
      <label className={labelCls}>
        <span>Name</span>
        <input
          type="text"
          value={name}
          onChange={(e) => setName(e.target.value)}
          autoComplete="name"
          aria-invalid={Boolean(errors.name)}
          aria-describedby={errors.name ? "contact-name-error" : undefined}
          className={inputCls}
        />
        {errors.name ? (
          <span className="mt-1 block text-sm font-medium text-red-700" id="contact-name-error" role="alert">
            {errors.name}
          </span>
        ) : null}
      </label>
      <label className={labelCls}>
        <span>Email</span>
        <input
          type="email"
          value={email}
          onChange={(e) => setEmail(e.target.value)}
          autoComplete="email"
          aria-invalid={Boolean(errors.email)}
          aria-describedby={errors.email ? "contact-email-error" : undefined}
          className={inputCls}
        />
        {errors.email ? (
          <span className="mt-1 block text-sm font-medium text-red-700" id="contact-email-error" role="alert">
            {errors.email}
          </span>
        ) : null}
      </label>
      <label className={labelCls}>
        <span>Topic</span>
        <select value={topic} onChange={(e) => setTopic(e.target.value)} className={inputCls}>
          {TOPICS.map((t) => (
            <option key={t} value={t}>
              {t}
            </option>
          ))}
        </select>
      </label>
      <label className={labelCls}>
        <span>Message</span>
        <textarea
          value={message}
          onChange={(e) => setMessage(e.target.value)}
          aria-invalid={Boolean(errors.message)}
          aria-describedby={errors.message ? "contact-message-error" : undefined}
          rows={5}
          className={inputCls}
        />
        {errors.message ? (
          <span className="mt-1 block text-sm font-medium text-red-700" id="contact-message-error" role="alert">
            {errors.message}
          </span>
        ) : null}
      </label>
      {serverError ? (
        <p role="alert" className="text-sm font-semibold text-red-700">{serverError}</p>
      ) : null}
      <button
        type="submit"
        disabled={sending}
        className="inline-flex min-h-11 items-center justify-center rounded-full bg-plum-dark px-7 py-3 text-sm font-bold text-white transition hover:bg-plum"
      >
        {sending ? "Sending…" : "Send message"}
      </button>
    </form>
  );
}
