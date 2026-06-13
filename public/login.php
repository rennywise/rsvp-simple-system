<?php
include_once '../config/session.php';

if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'admin') {
        header('Location: admin.php');
    } elseif ($_SESSION['role'] === 'organizer') {
        header('Location: organizer.php');
    } else {
        header('Location: rsvp.php');
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
  <title>Event RSVP — Sign In</title>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }

    :root {
      --ink: #0a0a0f;
      --surface: #ffffff;
      --muted: #6c6c7a;
      --accent: #c9a96e;
      --accent2: #8b5e3c;
      --border: rgba(0,0,0,0.09);
      --shadow: 0 32px 80px rgba(0,0,0,0.13);
    }

    html, body {
      height: 100%;
      font-family: 'DM Sans', sans-serif;
      background: #0e0c1a;
      overflow: hidden;
    }

    /* ── Canvas BG ── */
    #bgCanvas {
      position: fixed;
      inset: 0;
      width: 100%;
      height: 100%;
      z-index: 0;
    }

    /* ── Floating event images ── */
    .float-imgs {
      position: fixed;
      inset: 0;
      pointer-events: none;
      z-index: 1;
    }
    .float-img {
      position: absolute;
      border-radius: 16px;
      overflow: hidden;
      box-shadow: 0 20px 60px rgba(0,0,0,0.5);
      opacity: 0;
      animation: floatIn 1s ease forwards;
    }
    .float-img img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
      filter: saturate(0.9);
    }
    .float-img::after {
      content: '';
      position: absolute;
      inset: 0;
      background: linear-gradient(to bottom, transparent 50%, rgba(14,12,26,0.6));
    }

    /* ── Parallax tilt on each image ── */
    @keyframes floatIn {
      from { opacity: 0; transform: translateY(30px) scale(0.96); }
      to   { opacity: 1; transform: translateY(0) scale(1); }
    }
    @keyframes drift1 {
      0%, 100% { transform: translateY(0px) rotate(-2deg); }
      50%       { transform: translateY(-18px) rotate(-1.5deg); }
    }
    @keyframes drift2 {
      0%, 100% { transform: translateY(0px) rotate(3deg); }
      50%       { transform: translateY(-14px) rotate(2.5deg); }
    }
    @keyframes drift3 {
      0%, 100% { transform: translateY(0px) rotate(-1deg); }
      50%       { transform: translateY(-22px) rotate(-0.5deg); }
    }

    .fi1 { width: 220px; height: 300px; top: 6%; left: 3%;  animation-delay: 0.1s; }
    .fi2 { width: 170px; height: 230px; top: 55%; left: 1%; animation-delay: 0.3s; }
    .fi3 { width: 195px; height: 270px; top: 12%; right: 4%; animation-delay: 0.2s; }
    .fi4 { width: 160px; height: 210px; top: 62%; right: 3%; animation-delay: 0.5s; }
    .fi5 { width: 140px; height: 190px; top: 2%; right: 22%; animation-delay: 0.4s; }
    .fi6 { width: 130px; height: 175px; top: 72%; left: 22%; animation-delay: 0.6s; }

    .fi1 img { animation: drift1 7s ease-in-out infinite; }
    .fi2 img { animation: drift2 9s ease-in-out infinite; }
    .fi3 img { animation: drift3 8s ease-in-out infinite; }
    .fi4 img { animation: drift1 10s ease-in-out infinite; }
    .fi5 img { animation: drift2 6s ease-in-out infinite; }
    .fi6 img { animation: drift3 11s ease-in-out infinite; }

    /* label tags on floating images */
    .float-label {
      position: absolute;
      bottom: 12px;
      left: 12px;
      right: 12px;
      color: #fff;
      font-size: 11px;
      font-weight: 500;
      letter-spacing: 0.5px;
      z-index: 2;
    }

    /* ── Gradient vignette overlay ── */
    .vignette {
      position: fixed;
      inset: 0;
      z-index: 2;
      background:
        radial-gradient(ellipse 55% 80% at 50% 50%,
          transparent 0%,
          rgba(14,12,26,0.55) 70%,
          rgba(14,12,26,0.92) 100%
        );
      pointer-events: none;
    }

    /* ── Login Card ── */
    .page {
      position: fixed;
      inset: 0;
      z-index: 10;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 1rem;
    }

    .card {
      background: rgba(255,255,255,0.97);
      backdrop-filter: blur(24px);
      width: 100%;
      max-width: 400px;
      border-radius: 28px;
      padding: 2.75rem 2.5rem 2.5rem;
      box-shadow: var(--shadow), 0 0 0 1px rgba(255,255,255,0.15);
      animation: cardUp 0.8s cubic-bezier(0.16, 1, 0.3, 1) both;
      position: relative;
      overflow: hidden;
    }

    @keyframes cardUp {
      from { opacity: 0; transform: translateY(40px) scale(0.97); }
      to   { opacity: 1; transform: translateY(0) scale(1); }
    }

    /* Sheen sweep on load */
    .card::before {
      content: '';
      position: absolute;
      inset: 0;
      background: linear-gradient(105deg, transparent 40%, rgba(201,169,110,0.12) 50%, transparent 60%);
      animation: sheen 1.4s ease 0.6s both;
      pointer-events: none;
    }
    @keyframes sheen {
      from { transform: translateX(-100%); }
      to   { transform: translateX(200%); }
    }

    /* gold top bar */
    .card-topbar {
      position: absolute;
      top: 0; left: 0; right: 0;
      height: 4px;
      background: linear-gradient(90deg, var(--accent2), var(--accent), var(--accent2));
      border-radius: 28px 28px 0 0;
    }

    /* Brand */
    .brand {
      text-align: center;
      margin-bottom: 2.25rem;
    }
    .brand-logo {
      width: 56px; height: 56px;
      background: linear-gradient(135deg, #1a1226, #2d1f42);
      border-radius: 18px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      margin-bottom: 1rem;
      box-shadow: 0 8px 24px rgba(0,0,0,0.18), 0 0 0 1px rgba(201,169,110,0.3);
      animation: logoPop 0.6s cubic-bezier(0.34, 1.56, 0.64, 1) 0.2s both;
    }
    @keyframes logoPop {
      from { transform: scale(0.4) rotate(-15deg); opacity: 0; }
      to   { transform: scale(1) rotate(0); opacity: 1; }
    }
    .brand-logo svg { width: 26px; height: 26px; }
    .brand h1 {
      font-family: 'Playfair Display', serif;
      font-size: 1.55rem;
      font-weight: 700;
      color: var(--ink);
      letter-spacing: -0.5px;
      animation: fadeSlide 0.7s ease 0.3s both;
    }
    .brand p {
      font-size: 0.8rem;
      color: var(--muted);
      margin-top: 0.2rem;
      font-weight: 300;
      animation: fadeSlide 0.7s ease 0.4s both;
    }
    @keyframes fadeSlide {
      from { opacity: 0; transform: translateY(8px); }
      to   { opacity: 1; transform: translateY(0); }
    }

    /* Fields */
    .field {
      position: relative;
      margin-bottom: 1rem;
      animation: fadeSlide 0.7s ease 0.5s both;
    }
    .field:last-of-type { animation-delay: 0.6s; }

    .field input {
      width: 100%;
      height: 56px;
      background: #f7f7f9;
      border: 1.5px solid #e8e8ee;
      border-radius: 14px;
      padding: 1.3rem 0.9rem 0.4rem 0.9rem;
      font-size: 0.92rem;
      font-family: 'DM Sans', sans-serif;
      color: var(--ink);
      outline: none;
      transition: border-color 0.25s, background 0.25s, box-shadow 0.25s;
    }
    .field input:focus {
      border-color: var(--accent);
      background: #fff;
      box-shadow: 0 0 0 4px rgba(201,169,110,0.12);
    }
    .field input.is-invalid {
      border-color: #e34b4b;
      box-shadow: 0 0 0 4px rgba(227,75,75,0.08);
    }
    .field label {
      position: absolute;
      left: 0.9rem;
      top: 1rem;
      font-size: 0.9rem;
      color: #aaa;
      font-weight: 400;
      pointer-events: none;
      transition: all 0.2s ease;
    }
    .field input:focus ~ label,
    .field input:not(:placeholder-shown) ~ label {
      top: 0.38rem;
      font-size: 0.67rem;
      font-weight: 500;
      color: var(--accent2);
      letter-spacing: 0.3px;
    }

    /* pass toggle */
    .pass-wrap input { padding-right: 2.8rem; }
    .eye-btn {
      position: absolute;
      right: 0.85rem;
      top: 50%;
      transform: translateY(-50%);
      background: none;
      border: none;
      cursor: pointer;
      color: #bbb;
      padding: 0.2rem;
      line-height: 1;
      transition: color 0.2s;
    }
    .eye-btn:hover { color: var(--ink); }

    /* errors */
    .field-error {
      font-size: 0.72rem;
      color: #e34b4b;
      margin-top: 0.28rem;
      padding-left: 0.2rem;
      display: none;
    }

    /* Sign-in btn */
    .btn-signin {
      width: 100%;
      height: 52px;
      background: linear-gradient(135deg, #1a1226 0%, #2d1f42 100%);
      color: #fff;
      border: none;
      border-radius: 14px;
      font-family: 'DM Sans', sans-serif;
      font-size: 0.92rem;
      font-weight: 500;
      letter-spacing: 0.3px;
      cursor: pointer;
      position: relative;
      overflow: hidden;
      margin-top: 0.5rem;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 0.5rem;
      transition: transform 0.2s, box-shadow 0.2s;
      animation: fadeSlide 0.7s ease 0.7s both;
      box-shadow: 0 8px 24px rgba(26,18,38,0.25);
    }
    .btn-signin::before {
      content: '';
      position: absolute;
      inset: 0;
      background: linear-gradient(135deg, rgba(201,169,110,0.18), transparent);
      opacity: 0;
      transition: opacity 0.3s;
    }
    .btn-signin:hover:not(:disabled)::before { opacity: 1; }
    .btn-signin:hover:not(:disabled) {
      transform: translateY(-2px);
      box-shadow: 0 14px 36px rgba(26,18,38,0.35);
    }
    .btn-signin:active:not(:disabled) { transform: translateY(0); }
    .btn-signin:disabled { opacity: 0.6; cursor: not-allowed; }

    .spinner {
      display: none;
      width: 18px; height: 18px;
      border: 2px solid rgba(255,255,255,0.3);
      border-top-color: #fff;
      border-radius: 50%;
      animation: spin 0.7s linear infinite;
    }
    .btn-signin.loading .spinner { display: block; }
    .btn-signin.loading .btn-text { display: none; }
    @keyframes spin { to { transform: rotate(360deg); } }

    /* shake */
    .shake { animation: shake 0.42s cubic-bezier(.36,.07,.19,.97) both; }
    @keyframes shake {
      10%,90% { transform: translate3d(-2px,0,0); }
      20%,80% { transform: translate3d(3px,0,0); }
      30%,50%,70% { transform: translate3d(-4px,0,0); }
      40%,60% { transform: translate3d(4px,0,0); }
    }

    /* footer */
    .footer {
      text-align: center;
      margin-top: 1.75rem;
      font-size: 0.72rem;
      color: #b0b0bc;
      letter-spacing: 0.3px;
      animation: fadeSlide 0.7s ease 0.8s both;
    }

    /* ripple on btn click */
    .ripple {
      position: absolute;
      border-radius: 50%;
      background: rgba(255,255,255,0.25);
      transform: scale(0);
      animation: rippleAnim 0.55s ease;
      pointer-events: none;
    }
    @keyframes rippleAnim {
      to { transform: scale(4); opacity: 0; }
    }

    /* ── RESPONSIVE: Login ── */
    @media (max-width: 768px) {
      html, body { overflow: auto; }
      .fi1,.fi2,.fi3,.fi4,.fi5,.fi6 { display: none; }
      .cursor-glow { display: none; }
      .page { padding: 1.25rem 1rem; align-items: center; min-height: 100dvh; }
      .card { border-radius: 24px; padding: 2rem 1.5rem 1.75rem; max-width: 100%; }
      .brand h1 { font-size: 1.35rem; }
      .btn-signin { height: 48px; font-size: 0.9rem; }
    }
    @media (max-width: 480px) {
      .page { padding: 1rem 0.75rem; }
      .card { padding: 1.75rem 1.25rem 1.5rem; border-radius: 20px; }
      .brand-logo { width: 48px; height: 48px; border-radius: 14px; }
      .brand h1 { font-size: 1.2rem; }
      .brand p  { font-size: 0.75rem; }
      .field input { height: 52px; font-size: 0.88rem; }
      .brand { margin-bottom: 1.75rem; }
    }
    @media (min-width: 769px) and (max-width: 1100px) {
      .fi2,.fi4,.fi6 { display: none; }
      .fi1 { width: 160px; height: 220px; }
      .fi3 { width: 145px; height: 200px; }
      .fi5 { width: 110px; height: 150px; }
    }

    /* ── Cursor glow ── */
    .cursor-glow {
      position: fixed;
      width: 320px; height: 320px;
      border-radius: 50%;
      background: radial-gradient(circle, rgba(201,169,110,0.08) 0%, transparent 70%);
      pointer-events: none;
      z-index: 3;
      transform: translate(-50%, -50%);
      transition: left 0.12s ease, top 0.12s ease;
    }
  </style>
</head>
<body>

<!-- BG Canvas -->
<canvas id="bgCanvas"></canvas>

<!-- Cursor glow -->
<div class="cursor-glow" id="cursorGlow"></div>

<!-- Floating event images using picsum/via.placeholder with event themes -->
<div class="float-imgs">
  <!-- Using abstract placeholder colors themed to events -->
  <div class="float-img fi1">
    <img src="https://images.unsplash.com/photo-1492684223066-81342ee5ff30?w=440&h=600&fit=crop&auto=format&q=80" alt="">
    <div class="float-label">Concerts & Music</div>
  </div>
  <div class="float-img fi2">
    <img src="https://images.unsplash.com/photo-1511578314322-379afb476865?w=340&h=460&fit=crop&auto=format&q=80" alt="">
    <div class="float-label">Corporate Events</div>
  </div>
  <div class="float-img fi3">
    <img src="https://images.unsplash.com/photo-1519671482749-fd09be7ccebf?w=390&h=540&fit=crop&auto=format&q=80" alt="">
    <div class="float-label">Celebrations</div>
  </div>
  <div class="float-img fi4">
    <img src="https://images.unsplash.com/photo-1540575467063-178a50c2df87?w=320&h=420&fit=crop&auto=format&q=80" alt="">
    <div class="float-label">Conferences</div>
  </div>
  <div class="float-img fi5">
    <img src="https://images.unsplash.com/photo-1464366400600-7168b8af9bc3?w=280&h=380&fit=crop&auto=format&q=80" alt="">
    <div class="float-label">Weddings</div>
  </div>
  <div class="float-img fi6">
    <img src="https://images.unsplash.com/photo-1530103862676-de8c9debad1d?w=260&h=350&fit=crop&auto=format&q=80" alt="">
    <div class="float-label">Galas</div>
  </div>
</div>

<!-- Vignette -->
<div class="vignette"></div>

<!-- Login page -->
<div class="page">
  <div class="card" id="loginCard">
    <div class="card-topbar"></div>

    <div class="brand">
      <div class="brand-logo">
        <svg viewBox="0 0 26 26" fill="none" xmlns="http://www.w3.org/2000/svg">
          <rect x="3" y="4" width="20" height="19" rx="3" stroke="#c9a96e" stroke-width="1.8"/>
          <line x1="3" y1="9" x2="23" y2="9" stroke="#c9a96e" stroke-width="1.8"/>
          <line x1="8" y1="2" x2="8" y2="7" stroke="#c9a96e" stroke-width="1.8" stroke-linecap="round"/>
          <line x1="18" y1="2" x2="18" y2="7" stroke="#c9a96e" stroke-width="1.8" stroke-linecap="round"/>
          <rect x="7" y="13" width="4" height="3" rx="1" fill="#c9a96e" opacity="0.7"/>
          <rect x="13" y="13" width="4" height="3" rx="1" fill="#c9a96e" opacity="0.4"/>
          <rect x="7" y="18" width="4" height="3" rx="1" fill="#c9a96e" opacity="0.4"/>
        </svg>
      </div>
      <h1>Welcome back</h1>
      <p>Sign in to manage your events</p>
    </div>

    <form id="loginForm" novalidate>

      <div class="field">
        <input type="email" id="email" name="email" placeholder=" " required autocomplete="email">
        <label for="email">Email address</label>
        <div class="field-error" id="emailErr">Email is required</div>
      </div>

      <div class="field pass-wrap">
        <input type="password" id="password" name="password" placeholder=" " required autocomplete="current-password">
        <label for="password">Password</label>
        <button type="button" class="eye-btn" id="togglePass" aria-label="Toggle password visibility">
          <svg id="iconShow" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
          <svg id="iconHide" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
        </button>
        <div class="field-error" id="passErr">Password is required</div>
      </div>

      <button type="submit" class="btn-signin" id="btnSubmit">
        <div class="spinner"></div>
        <span class="btn-text">Sign In</span>
      </button>
    </form>

    <div class="footer">Event RSVP &amp; Attendance Management</div>
  </div>
</div>

<script>
/* ── Canvas particle field ── */
const canvas = document.getElementById('bgCanvas');
const ctx = canvas.getContext('2d');
let W, H, particles = [], stars = [];

function resize() {
  W = canvas.width  = window.innerWidth;
  H = canvas.height = window.innerHeight;
}
resize();
window.addEventListener('resize', resize);

/* stars */
for (let i = 0; i < 180; i++) {
  stars.push({
    x: Math.random(),
    y: Math.random(),
    r: Math.random() * 1.3 + 0.2,
    a: Math.random(),
    speed: Math.random() * 0.0004 + 0.0001
  });
}

/* particles */
function mkParticle() {
  return {
    x: Math.random() * W,
    y: H + 20,
    vx: (Math.random() - 0.5) * 0.5,
    vy: -(Math.random() * 0.8 + 0.3),
    life: 0,
    maxLife: Math.random() * 180 + 80,
    r: Math.random() * 2.5 + 0.5,
    hue: Math.random() * 30 + 30
  };
}
for (let i = 0; i < 60; i++) {
  const p = mkParticle();
  p.y = Math.random() * H;
  p.life = Math.random() * p.maxLife;
  particles.push(p);
}

let t = 0;
function loop() {
  ctx.clearRect(0, 0, W, H);

  /* deep bg */
  const bg = ctx.createLinearGradient(0, 0, 0, H);
  bg.addColorStop(0, '#06040f');
  bg.addColorStop(1, '#0e0c1a');
  ctx.fillStyle = bg;
  ctx.fillRect(0, 0, W, H);

  /* stars */
  t += 0.003;
  stars.forEach(s => {
    s.a = 0.35 + Math.sin(t * s.speed * 200) * 0.35;
    ctx.beginPath();
    ctx.arc(s.x * W, s.y * H, s.r, 0, Math.PI * 2);
    ctx.fillStyle = `rgba(255,245,230,${s.a})`;
    ctx.fill();
  });

  /* particles */
  particles.forEach((p, i) => {
    p.x += p.vx;
    p.y += p.vy;
    p.life++;
    if (p.life > p.maxLife) {
      particles[i] = mkParticle();
      return;
    }
    const prog = p.life / p.maxLife;
    const alpha = Math.sin(prog * Math.PI) * 0.55;
    ctx.beginPath();
    ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
    ctx.fillStyle = `hsla(${p.hue},70%,75%,${alpha})`;
    ctx.fill();
  });

  /* subtle aurora band */
  const aurora = ctx.createLinearGradient(0, H * 0.6, W, H * 0.9);
  aurora.addColorStop(0, 'rgba(139,94,60,0.04)');
  aurora.addColorStop(0.4, 'rgba(201,169,110,0.07)');
  aurora.addColorStop(0.7, 'rgba(100,60,150,0.05)');
  aurora.addColorStop(1, 'rgba(139,94,60,0.03)');
  ctx.fillStyle = aurora;
  ctx.fillRect(0, 0, W, H);

  requestAnimationFrame(loop);
}
loop();

/* ── Cursor glow ── */
const glow = document.getElementById('cursorGlow');
window.addEventListener('mousemove', e => {
  glow.style.left = e.clientX + 'px';
  glow.style.top  = e.clientY + 'px';
});

/* ── Mouse-tilt on card ── */
const card = document.getElementById('loginCard');
document.addEventListener('mousemove', e => {
  const rect = card.getBoundingClientRect();
  const cx = rect.left + rect.width / 2;
  const cy = rect.top  + rect.height / 2;
  const dx = (e.clientX - cx) / window.innerWidth;
  const dy = (e.clientY - cy) / window.innerHeight;
  card.style.transform = `perspective(1000px) rotateY(${dx * 5}deg) rotateX(${-dy * 4}deg)`;
});
document.addEventListener('mouseleave', () => {
  card.style.transform = '';
  card.style.transition = 'transform 0.6s ease';
  setTimeout(() => card.style.transition = '', 600);
});

/* ── Form logic ── */
const form    = document.getElementById('loginForm');
const emailIn = document.getElementById('email');
const passIn  = document.getElementById('password');
const btn     = document.getElementById('btnSubmit');
const toggleBtn = document.getElementById('togglePass');

toggleBtn.addEventListener('click', () => {
  const show = passIn.type === 'password';
  passIn.type = show ? 'text' : 'password';
  document.getElementById('iconShow').style.display = show ? 'none' : '';
  document.getElementById('iconHide').style.display = show ? ''     : 'none';
});

[emailIn, passIn].forEach(el => {
  el.addEventListener('input', () => {
    el.classList.remove('is-invalid');
    document.getElementById(el.id === 'email' ? 'emailErr' : 'passErr').style.display = 'none';
  });
});

function triggerShake() {
  card.classList.add('shake');
  setTimeout(() => card.classList.remove('shake'), 450);
}

/* ripple */
btn.addEventListener('click', e => {
  const r = document.createElement('span');
  r.className = 'ripple';
  const rect = btn.getBoundingClientRect();
  const size = Math.max(rect.width, rect.height);
  r.style.cssText = `width:${size}px;height:${size}px;left:${e.clientX-rect.left-size/2}px;top:${e.clientY-rect.top-size/2}px`;
  btn.appendChild(r);
  setTimeout(() => r.remove(), 600);
});

form.addEventListener('submit', async e => {
  e.preventDefault();
  let err = false;
  if (!emailIn.value.trim()) {
    emailIn.classList.add('is-invalid');
    document.getElementById('emailErr').style.display = 'block';
    err = true;
  }
  if (!passIn.value) {
    passIn.classList.add('is-invalid');
    document.getElementById('passErr').style.display = 'block';
    err = true;
  }
  if (err) { triggerShake(); return; }

  btn.classList.add('loading');
  btn.disabled = true;

  try {
    const res  = await fetch('/itelectEXAM/API/login/login_handler.php', {
      method: 'POST',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      body: new FormData(form)
    });
    const data = await res.json();

    if (data.success) {
      await Swal.mixin({
        toast: true, position: 'top-end',
        showConfirmButton: false, timer: 1500, timerProgressBar: true
      }).fire({ icon: 'success', title: data.message });

      if (data.role === 'admin')          window.location.href = 'admin.php';
      else if (data.role === 'organizer') window.location.href = 'organizer.php';
      else                                window.location.href = 'rsvp.php';
    } else {
      throw new Error(data.message);
    }
  } catch (error) {
    btn.classList.remove('loading');
    btn.disabled = false;
    triggerShake();
    Swal.fire({
      icon: 'error',
      title: 'Sign in failed',
      text: error.message || 'Invalid email or password.',
      confirmButtonColor: '#2d1f42',
      confirmButtonText: 'Try Again'
    });
  }
});

/* ── Subtle parallax on floating images via mouse ── */
const floatImgs = document.querySelectorAll('.float-img');
document.addEventListener('mousemove', e => {
  const mx = (e.clientX / window.innerWidth  - 0.5) * 2;
  const my = (e.clientY / window.innerHeight - 0.5) * 2;
  floatImgs.forEach((el, i) => {
    const depth = (i % 3 + 1) * 6;
    const ox = mx * depth;
    const oy = my * depth;
    el.style.transform = `translate(${ox}px, ${oy}px)`;
    el.style.transition = 'transform 0.4s ease';
  });
});
</script>
</body>
</html>