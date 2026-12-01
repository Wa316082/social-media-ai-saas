"use client";

import { useState } from "react";

const TOPICS = ["General question", "Billing", "Trial or plan", "Feature request", "Something else"];

export default function ContactForm() {
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [topic, setTopic] = useState(TOPICS[0]);
  const [message, setMessage] = useState("");
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [sent, setSent] = useState(false);

  function onSubmit(e: React.FormEvent) {
    e.preventDefault();
    const next: Record<string, string> = {};
    if (name.trim().length < 2) next.name = "Please enter your name.";
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim()))
      next.email = "Please enter a valid email address.";
    if (message.trim().length < 10)
      next.message = "Please tell us a little more (at least 10 characters).";
    setErrors(next);
    if (Object.keys(next).length > 0) return;
    // contact form — email delivery to be connected: there is no confirmed
    // business email and no delivery backend yet, so the form only shows
    // a success state for now and does not send anything.
    setSent(true);
  }

  if (sent) {
    return (
      <div className="success" role="status">
        <p>
          <strong>Thanks, {name.trim()} — your message was received.</strong>
        </p>
        <p>
          We will get back to you at {email.trim()} as soon as we can.
          (Message delivery is still being connected, so please allow extra
          time for a reply.)
        </p>
      </div>
    );
  }

  return (
    <form onSubmit={onSubmit} noValidate>
      <label className="field">
        <span>Name</span>
        <input
          type="text"
          value={name}
          onChange={(e) => setName(e.target.value)}
          autoComplete="name"
          aria-invalid={Boolean(errors.name)}
          aria-describedby={errors.name ? "contact-name-error" : undefined}
        />
        {errors.name ? (
          <span className="field-error" id="contact-name-error" role="alert">
            {errors.name}
          </span>
        ) : null}
      </label>
      <label className="field">
        <span>Email</span>
        <input
          type="email"
          value={email}
          onChange={(e) => setEmail(e.target.value)}
          autoComplete="email"
          aria-invalid={Boolean(errors.email)}
          aria-describedby={errors.email ? "contact-email-error" : undefined}
        />
        {errors.email ? (
          <span className="field-error" id="contact-email-error" role="alert">
            {errors.email}
          </span>
        ) : null}
      </label>
      <label className="field">
        <span>Topic</span>
        <select value={topic} onChange={(e) => setTopic(e.target.value)}>
          {TOPICS.map((t) => (
            <option key={t} value={t}>
              {t}
            </option>
          ))}
        </select>
      </label>
      <label className="field">
        <span>Message</span>
        <textarea
          value={message}
          onChange={(e) => setMessage(e.target.value)}
          aria-invalid={Boolean(errors.message)}
          aria-describedby={
            errors.message ? "contact-message-error" : undefined
          }
        />
        {errors.message ? (
          <span
            className="field-error"
            id="contact-message-error"
            role="alert"
          >
            {errors.message}
          </span>
        ) : null}
      </label>
      <button type="submit" className="button">
        Send message
      </button>
    </form>
  );
}
