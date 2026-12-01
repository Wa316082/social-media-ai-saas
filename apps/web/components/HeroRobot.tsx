/**
 * HeroRobot — an ORIGINAL hand-drawn vector robot for Socirova's hero,
 * recreating the reference image (glossy white/lavender 3D robot with
 * violet eyes and headphones, holding a phone with hearts and chat
 * bubbles) as inline SVG. The PNG reference was used only while drawing
 * it and is not committed — this vector is the hero visual.
 *
 * Front-facing, deliberately simple shapes + gradients so it reads as a
 * polished illustration, not a stick figure: glossy head, violet dome
 * cap, glowing violet eyes, headphone rings, a hand holding a phone,
 * floating hearts and sparkles, soft lilac glow underneath.
 */
export default function HeroRobot() {
  return (
    <svg
      viewBox="0 0 520 560"
      role="img"
      aria-label="Socirova's AI robot — a friendly white robot with violet eyes and headphones, holding a phone with hearts and chat bubbles"
      className="h-auto w-full max-w-[460px]"
    >
      <defs>
        <radialGradient id="headGloss" cx="38%" cy="26%" r="75%">
          <stop offset="0%" stopColor="#ffffff" />
          <stop offset="55%" stopColor="#f6f0fd" />
          <stop offset="100%" stopColor="#ddd0f2" />
        </radialGradient>
        <linearGradient id="domeCap" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stopColor="#e9c6f2" />
          <stop offset="55%" stopColor="#d9a6fd" />
          <stop offset="100%" stopColor="#b07fe0" />
        </linearGradient>
        <radialGradient id="eyeGlow" cx="50%" cy="42%" r="60%">
          <stop offset="0%" stopColor="#a855f7" />
          <stop offset="45%" stopColor="#6d28d9" />
          <stop offset="100%" stopColor="#2a0e45" />
        </radialGradient>
        <linearGradient id="bodyGloss" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="#ffffff" />
          <stop offset="100%" stopColor="#d9c8f0" />
        </linearGradient>
        <linearGradient id="phoneScreen" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stopColor="#7c3aed" />
          <stop offset="55%" stopColor="#4c1d95" />
          <stop offset="100%" stopColor="#2a0e45" />
        </linearGradient>
        <radialGradient id="groundGlow" cx="50%" cy="50%" r="50%">
          <stop offset="0%" stopColor="#9364b3" stopOpacity="0.35" />
          <stop offset="100%" stopColor="#9364b3" stopOpacity="0" />
        </radialGradient>
        <filter id="softBlur" x="-40%" y="-40%" width="180%" height="180%">
          <feGaussianBlur stdDeviation="6" />
        </filter>
        <filter id="eyeBlur" x="-40%" y="-40%" width="180%" height="180%">
          <feGaussianBlur stdDeviation="3" />
        </filter>
      </defs>

      {/* soft lilac glow under the robot */}
      <ellipse cx="260" cy="528" rx="190" ry="28" fill="url(#groundGlow)" />

      {/* soft lilac glow behind the head (the page adds its own sunburst
          rays behind the whole visual — no rays inside the SVG, they
          rendered as lumps around the head) */}
      <circle cx="260" cy="235" r="205" fill="#ffffff" opacity="0.18" />

      {/* shoulders / torso */}
      <path
        d="M110 560 C110 470 170 440 260 440 C350 440 410 470 410 560 Z"
        fill="url(#bodyGloss)"
        stroke="#422948"
        strokeOpacity="0.12"
        strokeWidth="2"
      />
      {/* chest light */}
      <ellipse cx="260" cy="500" rx="52" ry="16" fill="#e9c6f2" opacity="0.7" />
      <circle cx="260" cy="500" r="7" fill="#9364b3" />

      {/* neck */}
      <rect x="228" y="408" width="64" height="42" rx="14" fill="#e6dcf5" />
      <rect x="228" y="408" width="64" height="10" rx="5" fill="#9364b3" opacity="0.45" />

      {/* head */}
      <ellipse
        cx="260"
        cy="245"
        rx="172"
        ry="182"
        fill="url(#headGloss)"
        stroke="#422948"
        strokeOpacity="0.1"
        strokeWidth="2"
      />
      {/* violet dome cap */}
      <path
        d="M96 210 C96 108 170 62 260 62 C350 62 424 108 424 210 C400 168 340 150 260 150 C180 150 120 168 96 210 Z"
        fill="url(#domeCap)"
        opacity="0.95"
      />
      <path
        d="M96 210 C120 168 180 150 260 150 C340 150 400 168 424 210"
        fill="none"
        stroke="#ffffff"
        strokeOpacity="0.7"
        strokeWidth="3"
        strokeLinecap="round"
      />
      {/* glossy highlights on the head */}
      <ellipse cx="185" cy="150" rx="52" ry="26" fill="#ffffff" opacity="0.75" transform="rotate(-18 185 150)" />
      <ellipse cx="330" cy="120" rx="26" ry="12" fill="#ffffff" opacity="0.5" transform="rotate(-12 330 120)" />

      {/* headphones: lavender band over the dome + ear cups */}
      <path
        d="M92 250 C92 120 160 66 260 66 C360 66 428 120 428 250"
        fill="none"
        stroke="#9364b3"
        strokeWidth="30"
        strokeLinecap="round"
        opacity="0.22"
      />
      <path
        d="M92 250 C92 120 160 66 260 66 C360 66 428 120 428 250"
        fill="none"
        stroke="#d9a6fd"
        strokeWidth="22"
        strokeLinecap="round"
      />
      {/* left ear cup */}
      <ellipse cx="88" cy="262" rx="42" ry="62" fill="#f6f0fd" stroke="#422948" strokeOpacity="0.12" strokeWidth="2" />
      <ellipse cx="88" cy="262" rx="34" ry="52" fill="none" stroke="#a855f7" strokeWidth="5" opacity="0.85" />
      <ellipse cx="88" cy="262" rx="24" ry="40" fill="#e9e2f7" />
      <ellipse cx="80" cy="246" rx="8" ry="12" fill="#ffffff" opacity="0.8" />
      {/* right ear cup */}
      <ellipse cx="432" cy="262" rx="42" ry="62" fill="#f6f0fd" stroke="#422948" strokeOpacity="0.12" strokeWidth="2" />
      <ellipse cx="432" cy="262" rx="34" ry="52" fill="none" stroke="#a855f7" strokeWidth="5" opacity="0.85" />
      <ellipse cx="432" cy="262" rx="24" ry="40" fill="#e9e2f7" />

      {/* eyes: glow, iris, pupil, highlights */}
      <ellipse cx="192" cy="268" rx="46" ry="52" fill="#a855f7" opacity="0.35" filter="url(#eyeBlur)" />
      <ellipse cx="328" cy="268" rx="46" ry="52" fill="#a855f7" opacity="0.35" filter="url(#eyeBlur)" />
      <ellipse cx="192" cy="268" rx="34" ry="40" fill="url(#eyeGlow)" />
      <ellipse cx="328" cy="268" rx="34" ry="40" fill="url(#eyeGlow)" />
      <ellipse cx="192" cy="272" rx="17" ry="21" fill="#12081a" />
      <ellipse cx="328" cy="272" rx="17" ry="21" fill="#12081a" />
      <circle cx="200" cy="252" r="9" fill="#ffffff" />
      <circle cx="336" cy="252" r="9" fill="#ffffff" />
      <circle cx="184" cy="284" r="4" fill="#ffffff" opacity="0.8" />
      <circle cx="320" cy="284" r="4" fill="#ffffff" opacity="0.8" />
      {/* happy eye arcs */}
      <path d="M158 232 Q192 214 226 232" fill="none" stroke="#422948" strokeWidth="4" strokeLinecap="round" opacity="0.55" />
      <path d="M294 232 Q328 214 362 232" fill="none" stroke="#422948" strokeWidth="4" strokeLinecap="round" opacity="0.55" />

      {/* small smile + cheek blush */}
      <path
        d="M232 348 Q260 368 288 348"
        fill="none"
        stroke="#422948"
        strokeWidth="5"
        strokeLinecap="round"
        opacity="0.7"
      />
      <ellipse cx="148" cy="330" rx="18" ry="10" fill="#f0a6d8" opacity="0.45" />
      <ellipse cx="372" cy="330" rx="18" ry="10" fill="#f0a6d8" opacity="0.45" />

      {/* raised arm + hand holding the phone */}
      <path
        d="M380 470 C416 432 436 382 446 332 L480 346 C470 400 448 450 412 492 Z"
        fill="url(#bodyGloss)"
        stroke="#422948"
        strokeOpacity="0.1"
        strokeWidth="2"
      />
      {/* phone */}
      <g transform="rotate(10 452 268)">
        <rect x="410" y="176" width="88" height="176" rx="18" fill="#12081a" />
        <rect x="417" y="184" width="74" height="160" rx="12" fill="url(#phoneScreen)" />
        {/* hearts on the screen */}
        <path d="M444 216 c-6-8-18-4-18 5 c0 8 10 13 18 20 c8-7 18-12 18-20 c0-9-12-13-18-5 z" fill="#f9a8d4" />
        <path d="M474 246 c-5-7-15-3-15 4 c0 7 8 11 15 17 c7-6 15-10 15-17 c0-7-10-11-15-4 z" fill="#ffffff" />
        <path d="M444 282 c-5-7-15-3-15 4 c0 7 8 11 15 17 c7-6 15-10 15-17 c0-7-10-11-15-4 z" fill="#f9a8d4" />
        {/* chat bubble on the screen */}
        <rect x="462" y="196" width="26" height="20" rx="9" fill="#ffffff" opacity="0.95" />
        <circle cx="469" cy="206" r="2" fill="#4c1d95" />
        <circle cx="475" cy="206" r="2" fill="#4c1d95" />
        <circle cx="481" cy="206" r="2" fill="#4c1d95" />
        <rect x="460" y="292" width="26" height="20" rx="9" fill="#ffffff" opacity="0.95" />
        <circle cx="467" cy="302" r="2" fill="#4c1d95" />
        <circle cx="473" cy="302" r="2" fill="#4c1d95" />
        <circle cx="479" cy="302" r="2" fill="#4c1d95" />
      </g>
      {/* fingers gripping the phone */}
      <g fill="#f6f0fd" stroke="#422948" strokeOpacity="0.12" strokeWidth="2">
        <rect x="482" y="238" width="28" height="18" rx="9" transform="rotate(10 496 247)" />
        <rect x="484" y="268" width="28" height="18" rx="9" transform="rotate(10 498 277)" />
        <rect x="482" y="298" width="28" height="18" rx="9" transform="rotate(10 496 307)" />
      </g>

      {/* floating hearts + chat bubbles around the phone */}
      <g>
        <path d="M84 392 c-7-9-20-4-20 6 c0 9 11 14 20 22 c9-8 20-13 20-22 c0-10-13-15-20-6 z" fill="#f472b6" opacity="0.9" />
        <path d="M436 118 c-5-7-15-3-15 4 c0 7 8 11 15 17 c7-6 15-10 15-17 c0-7-10-11-15-4 z" fill="#d9a6fd" />
        <rect x="392" y="392" width="34" height="26" rx="12" fill="#ffffff" />
        <circle cx="402" cy="405" r="2.5" fill="#9364b3" />
        <circle cx="409" cy="405" r="2.5" fill="#9364b3" />
        <circle cx="416" cy="405" r="2.5" fill="#9364b3" />
      </g>

      {/* sparkles */}
      <g fill="#ffffff">
        <path d="M120 120 l4 10 10 4 -10 4 -4 10 -4-10 -10-4 10-4 z" opacity="0.9" />
        <path d="M420 150 l3 8 8 3 -8 3 -3 8 -3-8 -8-3 8-3 z" opacity="0.8" />
        <path d="M96 320 l3 8 8 3 -8 3 -3 8 -3-8 -8-3 8-3 z" opacity="0.7" />
        <circle cx="452" cy="380" r="4" opacity="0.9" />
        <circle cx="70" cy="210" r="4" opacity="0.8" />
      </g>
      <g fill="#a855f7">
        <circle cx="150" cy="420" r="5" opacity="0.5" />
        <circle cx="392" cy="90" r="5" opacity="0.5" />
        <circle cx="470" cy="430" r="4" opacity="0.5" />
      </g>
    </svg>
  );
}
