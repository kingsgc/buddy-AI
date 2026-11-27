<?php
/**
 * Shared page shell — expects $pageTitle and optional $pageDescription / $hideNav / $hideFooter.
 *
 * Design system: white & blue "liquid" SaaS — soft blue surfaces, animated
 * fluid gradients, Inter type, light-first with an optional dark mode.
 * Component classes (.panel, .btn, .field, .chip, .badge… ) are CSS-variable
 * driven; a utility remap layer keeps raw Tailwind neutrals dark-safe.
 */
$platformName = setting('platform_name', 'Buddy');
$pageTitle = $pageTitle ?? $platformName . ' — WhatsApp AI Commerce';
$pageDescription = $pageDescription ?? 'Discover independent stores, browse their catalogue and buy in a WhatsApp chat powered by AI.';
$hideNav = $hideNav ?? false;
$navVendor = current_vendor();
$navAdmin = current_admin();
$navPath = basename($_SERVER['SCRIPT_NAME'] ?? '');
$navQuery = $_GET;
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($pageDescription) ?>">
    <meta name="theme-color" content="#2563eb">
    <link rel="icon" type="image/svg+xml" href="<?= e(app_url('assets/buddy-mark.svg')) ?>">
    <link rel="apple-touch-icon" href="<?= e(app_url('assets/buddy-touch-icon.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script>
        /* Apply the stored theme before first paint — no flash of the wrong theme. */
        (function () {
            try {
                /* Light (white + blue) is the default; dark is opt-in. */
                if (localStorage.getItem('buddy-theme') === 'dark') {
                    document.documentElement.classList.add('dark');
                }
            } catch (e) {}
        })();
        function toggleTheme() {
            var el = document.documentElement;
            var next = el.classList.contains('dark') ? 'light' : 'dark';
            el.classList.toggle('dark', next === 'dark');
            try { localStorage.setItem('buddy-theme', next); } catch (e) {}
            document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
                btn.setAttribute('aria-label', next === 'dark' ? 'Switch to light mode' : 'Switch to dark mode');
            });
        }
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                        display: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif']
                    },
                    colors: {
                        brand: {
                            50: '#eff6ff', 100: '#dbeafe', 200: '#bfdbfe', 300: '#93c5fd',
                            400: '#60a5fa', 500: '#3b82f6', 600: '#2563eb', 700: '#1d4ed8',
                            800: '#1e40af', 900: '#1e3a8a'
                        }
                    },
                    boxShadow: {
                        card: '0 1px 2px rgba(11,27,51,.05)',
                        lift: '0 2px 4px rgba(11,27,51,.05), 0 22px 48px -26px rgba(37,99,235,.45)'
                    }
                }
            }
        };
    </script>
    <style>
        /* ==========================================================================
           1. THEME TOKENS
           ========================================================================== */
        :root {
            color-scheme: light;
            --bg: #f6faff;
            --surface: #ffffff;
            --surface-2: #eff6ff;
            --surface-3: #e2edfd;
            --border: #dbe8fb;
            --border-strong: #c2d7f4;
            --text: #0b1b33;
            --text-2: #44546c;
            --text-3: #74849c;
            --accent: #2563eb;
            --accent-hover: #1d4ed8;
            --accent-soft: #60a5fa;
            --accent-fg: #ffffff;
            --glow: rgba(37,99,235,.35);

            --tint-accent-bg: #e8f1ff;  --tint-accent-fg: #1d4ed8;  --tint-accent-bd: #bfdbfe;
            --tint-info-bg:   #eff8ff;  --tint-info-fg:   #0369a1;  --tint-info-bd:   #bae6fd;
            --tint-success-bg:#ecfdf3;  --tint-success-fg:#027a48;  --tint-success-bd:#a9e9ca;
            --tint-warn-bg:   #fffaeb;  --tint-warn-fg:   #b54708;  --tint-warn-bd:   #fedf89;
            --tint-danger-bg: #fef3f2;  --tint-danger-fg: #b42318;  --tint-danger-bd: #fecdca;
            --tint-purple-bg: #ecfeff;  --tint-purple-fg: #0e7490;  --tint-purple-bd: #a5f3fc;
        }
        html.dark {
            color-scheme: dark;
            --bg: #070d1c;
            --surface: #0c1730;
            --surface-2: #102140;
            --surface-3: #16294c;
            --border: #1c2f53;
            --border-strong: #2a4068;
            --text: #eaf2ff;
            --text-2: #a8bad6;
            --text-3: #7288a8;
            --accent: #3b82f6;
            --accent-hover: #60a5fa;
            --accent-soft: #93c5fd;
            --accent-fg: #ffffff;
            --glow: rgba(59,130,246,.4);

            --tint-accent-bg: #12295c;  --tint-accent-fg: #93c5fd;  --tint-accent-bd: #1e4b8f;
            --tint-info-bg:   #0b2a44;  --tint-info-fg:   #7dd3fc;  --tint-info-bd:   #135b7a;
            --tint-success-bg:#0f2a1e;  --tint-success-fg:#6ee7b7;  --tint-success-bd:#1d5c40;
            --tint-warn-bg:   #33270f;  --tint-warn-fg:   #fdc158;  --tint-warn-bd:   #6b4f1a;
            --tint-danger-bg: #35171a;  --tint-danger-fg: #f98b84;  --tint-danger-bd: #7a2e2a;
            --tint-purple-bg: #0d2f3d;  --tint-purple-fg: #67e8f9;  --tint-purple-bd: #155e75;
        }

        html { color-scheme: light; background: var(--bg); }
        html.dark { color-scheme: dark; }
        body { background: transparent; color: var(--text-2); }

        /* ==========================================================================
           2. COMPONENTS (theme-aware)
           ========================================================================== */

        /* Surfaces */
        .panel { background: var(--surface); border: 1px solid var(--border); border-radius: 1.1rem; box-shadow: 0 1px 2px rgba(11,27,51,.04), 0 18px 40px -34px rgba(37,99,235,.4); }
        html.dark .panel { box-shadow: none; }
        .panel-soft { background: var(--surface-2); border: 1px solid var(--border); border-radius: .9rem; }

        /* Liquid glass card — hero + feature surfaces */
        .liquid-card {
            position: relative; overflow: hidden;
            background: linear-gradient(150deg, rgba(255,255,255,.96), rgba(239,246,255,.88) 60%, rgba(219,234,254,.7));
            border: 1px solid var(--border); border-radius: 1.25rem;
            box-shadow: 0 2px 4px rgba(11,27,51,.04), 0 34px 70px -46px var(--glow);
            backdrop-filter: blur(10px);
        }
        html.dark .liquid-card { background: linear-gradient(150deg, rgba(16,33,64,.95), rgba(12,23,48,.92)); }

        /* Liquid gradient text */
        .liquid-text {
            background-image: linear-gradient(100deg, #1d4ed8, #3b82f6 32%, #38bdf8 55%, #2563eb 78%);
            background-size: 240% 100%;
            -webkit-background-clip: text; background-clip: text; color: transparent;
            animation: liquidFlow 9s ease-in-out infinite;
        }
        html.dark .liquid-text { background-image: linear-gradient(100deg, #93c5fd, #60a5fa 35%, #7dd3fc 60%, #93c5fd); }

        /* Ambient animated blobs (one fixed layer per page) */
        .liquid-layer { position: fixed; inset: 0; z-index: -2; overflow: hidden; pointer-events: none; }
        .liquid-blob {
            position: absolute; display: block;
            filter: blur(72px); opacity: .55;
            background: radial-gradient(circle at 32% 30%, #bfdbfe, #60a5fa 58%, rgba(37,99,235,0) 74%);
            border-radius: 44% 56% 58% 42% / 48% 42% 58% 52%;
            animation: liquidDrift 26s ease-in-out infinite alternate, liquidMorph 16s ease-in-out infinite;
            will-change: transform, border-radius;
        }
        .liquid-blob-a { width: 48vw; height: 48vw; top: -18vw; right: -12vw; animation-duration: 24s, 14s; }
        .liquid-blob-b { width: 38vw; height: 38vw; top: 38vh; left: -14vw; opacity: .4; animation-duration: 30s, 18s; animation-direction: alternate-reverse, alternate; }
        .liquid-blob-c { width: 30vw; height: 30vw; bottom: -12vw; right: 8vw; opacity: .32; background: radial-gradient(circle at 40% 35%, #a5f3fc, #38bdf8 60%, rgba(56,189,248,0) 76%); animation-duration: 22s, 20s; }
        html.dark .liquid-blob { opacity: .3; }

        @keyframes liquidFlow { 0%, 100% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } }
        @keyframes liquidDrift {
            0%   { transform: translate3d(0, 0, 0) scale(1); }
            50%  { transform: translate3d(-4vw, 3vh, 0) scale(1.08); }
            100% { transform: translate3d(3vw, -2vh, 0) scale(.96); }
        }
        @keyframes liquidMorph {
            0%, 100% { border-radius: 44% 56% 58% 42% / 48% 42% 58% 52%; }
            50%      { border-radius: 58% 42% 38% 62% / 56% 62% 38% 44%; }
        }
        .mascot-float { animation: mascotFloat 7s ease-in-out infinite; }
        @keyframes mascotFloat { 0%, 100% { transform: translateY(-8px); } 50% { transform: translateY(10px); } }
        .buddy-twinkle { transform-box: fill-box; transform-origin: center; animation: twinkle 3.8s ease-in-out infinite; }
        @keyframes twinkle { 0%, 100% { opacity: .4; transform: scale(.9); } 50% { opacity: 1; transform: scale(1.12); } }

        /* Type */
        .eyebrow { font-size: .72rem; font-weight: 600; letter-spacing: .12em; text-transform: uppercase; color: var(--tint-accent-fg); }
        .h-section { font-family: Inter, ui-sans-serif, system-ui, sans-serif; font-weight: 700; letter-spacing: -.025em; color: var(--text); }
        .text-muted { color: var(--text-2); }
        .text-dim { color: var(--text-3); }

        /* Form controls */
        .field { width: 100%; border-radius: .625rem; border: 1px solid var(--border-strong); background: var(--surface); padding: .6rem .85rem; font-size: .875rem; color: var(--text); outline: none; transition: border-color .15s, box-shadow .15s; }
        .field::placeholder { color: var(--text-3); }
        .field:focus { border-color: var(--accent); box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 18%, transparent); }
        select.field option { background: var(--surface); color: var(--text); }
        .field[readonly] { background: var(--surface-2); color: var(--text-2); }
        .label { display: block; margin-bottom: .35rem; font-size: .72rem; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: var(--text-2); }

        /* Buttons — every variant is fully self-contained: pages use `.btn-primary`
           etc. WITHOUT the `.btn` class, and preflight renders <svg> as display:block,
           so layout (inline-flex, gap, padding) must live on each variant too. */
        .btn, .btn-primary, .btn-secondary, .btn-danger, .btn-ghost {
            display: inline-flex; align-items: center; justify-content: center; gap: .5rem;
            border-radius: .625rem; padding: .6rem 1.05rem; font-size: .875rem; font-weight: 600;
            line-height: 1.35; vertical-align: middle;
            transition: background .15s, border-color .15s, color .15s, transform .1s;
        }
        .btn:active { transform: translateY(1px); }
        .btn-primary {
            background-color: var(--accent);
            background-image: linear-gradient(100deg, #2563eb, #3b82f6 48%, #2563eb);
            background-size: 220% 100%; background-position: 0% 50%;
            color: var(--accent-fg);
            box-shadow: 0 1px 2px rgba(11,27,51,.08), 0 12px 26px -16px var(--glow);
            transition: background-position .45s ease, box-shadow .2s, transform .1s;
        }
        .btn-primary:hover { background-position: 100% 50%; box-shadow: 0 2px 6px rgba(11,27,51,.1), 0 16px 30px -14px var(--glow); }
        .btn-primary:disabled { opacity: .55; cursor: not-allowed; }
        .btn-secondary { background: var(--surface); border: 1px solid var(--border-strong); color: var(--text); }
        .btn-secondary:hover { background: var(--surface-2); }
        .btn-danger { background: var(--surface); border: 1px solid var(--tint-danger-bd); color: var(--tint-danger-fg); }
        .btn-danger:hover { background: var(--tint-danger-fg); border-color: var(--tint-danger-fg); color: #ffffff; }
        html.dark .btn-danger:hover { color: #1a0b0b; }
        .btn-ghost { border: 1px solid var(--border); padding: .55rem .95rem; font-weight: 500; color: var(--text); background: transparent; }
        .btn-ghost:hover { background: var(--surface-2); border-color: var(--border-strong); }

        /* Icon button (theme toggle, toolbar actions) */
        .icon-btn { display: inline-flex; align-items: center; justify-content: center; height: 2.25rem; width: 2.25rem; flex-shrink: 0; border-radius: .625rem; border: 1px solid var(--border); background: var(--surface); color: var(--text-2); transition: background .15s, border-color .15s, color .15s; }
        .icon-btn:hover { background: var(--surface-2); color: var(--text); border-color: var(--border-strong); }

        /* Chips & badges */
        .chip { display: inline-flex; align-items: center; gap: .35rem; border-radius: 999px; border: 1px solid var(--border); background: var(--surface); padding: .3rem .7rem; font-size: .75rem; color: var(--text-2); transition: border-color .15s, color .15s, background .15s; }
        .chip:hover { border-color: var(--accent); color: var(--tint-accent-fg); background: var(--tint-accent-bg); }
        .chip-active { border-color: var(--tint-accent-bd); background: var(--tint-accent-bg); color: var(--tint-accent-fg); font-weight: 600; }

        .badge { display: inline-flex; align-items: center; gap: .35rem; border-radius: 999px; border: 1px solid transparent; padding: .18rem .6rem; font-size: .7rem; font-weight: 600; letter-spacing: .02em; white-space: nowrap; }
        .badge-accent  { background: var(--tint-accent-bg);  color: var(--tint-accent-fg);  border-color: var(--tint-accent-bd); }
        .badge-info    { background: var(--tint-info-bg);    color: var(--tint-info-fg);    border-color: var(--tint-info-bd); }
        .badge-success { background: var(--tint-success-bg); color: var(--tint-success-fg); border-color: var(--tint-success-bd); }
        .badge-warning { background: var(--tint-warn-bg);    color: var(--tint-warn-fg);    border-color: var(--tint-warn-bd); }
        .badge-danger  { background: var(--tint-danger-bg);  color: var(--tint-danger-fg);  border-color: var(--tint-danger-bd); }
        .badge-neutral { background: var(--surface-2);       color: var(--text-2);          border-color: var(--border); }

        /* Store cover band (theme-aware gradient + soft drifting liquid) */
        .cover-gradient { background-image: linear-gradient(135deg, #c9defc, #eff6ff 48%, #f8fbff); }
        html.dark .cover-gradient { background-image: linear-gradient(135deg, #12295c, #0d1d3a 55%, #0c1730); }
        .cover-blob {
            position: absolute; display: block; pointer-events: none;
            filter: blur(34px); opacity: .7;
            background: radial-gradient(circle at 34% 30%, #dbeafe, #93c5fd 56%, rgba(147,197,253,0) 78%);
            border-radius: 46% 54% 52% 48% / 52% 46% 54% 48%;
            animation: liquidMorph 15s ease-in-out infinite;
        }
        html.dark .cover-blob { opacity: .32; background: radial-gradient(circle at 34% 30%, #1d4ed8, #1e3a8a 56%, rgba(30,58,138,0) 78%); }

        /* Soft hero glows (no hard gradient edges) */
        .liquid-glow {
            position: absolute; display: block; pointer-events: none;
            filter: blur(80px); opacity: .75;
            border-radius: 46% 54% 58% 42% / 48% 42% 58% 52%;
            animation: liquidMorph 18s ease-in-out infinite;
            will-change: border-radius;
        }
        html.dark .liquid-glow { opacity: .4; }

        /* Deep-blue liquid footer */
        .footer-liquid { background-image: linear-gradient(160deg, #0b1b33, #102a54 55%, #0b1b33); }
        html.dark .footer-liquid { background-image: linear-gradient(160deg, #060f22, #0b1b33 60%, #060f22); }

        /* Tables */
        .table-row { border-top: 1px solid var(--border); transition: background .15s; }
        .table-row:hover { background: var(--surface-2); }

        /* Sidebar links (console chrome) */
        .side-link { display: flex; align-items: center; gap: .7rem; border-radius: .625rem; padding: .55rem .75rem; font-size: .875rem; font-weight: 500; color: var(--text-2); transition: background .15s, color .15s; }
        .side-link:hover { background: var(--surface-2); color: var(--text); }
        .side-link.is-active { background: var(--tint-accent-bg); color: var(--tint-accent-fg); font-weight: 600; }

        /* Links */
        a.link { color: var(--tint-info-fg); }
        a.link:hover { text-decoration: underline; }

        /* Flash messages */
        .flash { display: flex; align-items: flex-start; gap: .6rem; border-radius: .75rem; border: 1px solid; padding: .7rem .95rem; font-size: .85rem; line-height: 1.45; box-shadow: 0 8px 24px -14px rgba(16,24,40,.35); }
        .flash-success { background: var(--tint-success-bg); border-color: var(--tint-success-bd); color: var(--tint-success-fg); }
        .flash-error   { background: var(--tint-danger-bg);  border-color: var(--tint-danger-bd);  color: var(--tint-danger-fg); }
        .flash-info    { background: var(--tint-info-bg);    border-color: var(--tint-info-bd);    color: var(--tint-info-fg); }

        /* Theme-toggle icon swap: moon in light mode, sun in dark mode */
        .ti-sun { display: none; }
        html.dark .ti-moon { display: none; }
        html.dark .ti-sun { display: block; }

        /* Utilities */
        .no-scrollbar { scrollbar-width: none; }
        .no-scrollbar::-webkit-scrollbar { display: none; }

        /* Motion */
        .fade-up { animation: fadeUp .55s cubic-bezier(.16,1,.3,1) both; }
        @keyframes fadeUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
        @media (prefers-reduced-motion: reduce) {
            .fade-up { animation: none; }
            .liquid-text, .liquid-blob, .cover-blob, .liquid-glow, .mascot-float, .buddy-twinkle { animation: none !important; }
            html { scroll-behavior: auto; }
            * { transition-duration: .01ms !important; }
        }

        ::selection { background: rgba(59,130,246,.22); }
        ::-webkit-scrollbar { width: 10px; height: 10px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: var(--border-strong); border-radius: 999px; border: 2px solid var(--bg); }
        ::-webkit-scrollbar-thumb:hover { background: var(--text-3); }

        /* ==========================================================================
           3. DARK-MODE UTILITY REMAP
           Raw Tailwind neutrals used across pages are re-pointed to theme tokens.
           Selectors use `html.dark` (specificity 0,2,1) so they beat any single
           utility + variant (0,2,0) without needing !important.
           ========================================================================== */
        /* Surfaces */
        html.dark .bg-white { background-color: var(--surface); }
        html.dark .bg-white\/95 { background-color: rgba(12,23,48,.95); }
        html.dark .bg-white\/90 { background-color: rgba(12,23,48,.9); }
        html.dark .bg-white\/75 { background-color: rgba(12,23,48,.8); }
        html.dark .bg-white\/5 { background-color: rgba(255,255,255,.04); }
        html.dark .bg-gray-50, html.dark .bg-slate-50 { background-color: var(--surface-2); }
        html.dark .bg-gray-50\/80 { background-color: rgba(16,33,64,.88); }
        html.dark .bg-gray-50\/70 { background-color: rgba(16,33,64,.82); }
        html.dark .bg-gray-50\/60 { background-color: rgba(16,33,64,.75); }
        html.dark .bg-gray-100, html.dark .bg-slate-100, html.dark .bg-gray-200 { background-color: var(--surface-3); }
        html.dark .bg-gray-300 { background-color: #2a4068; }
        html.dark .bg-gray-900 { background-color: #0b1730; }

        /* Text */
        html.dark .text-gray-900, html.dark .text-gray-800, html.dark .text-slate-700 { color: var(--text); }
        html.dark .text-slate-600, html.dark .text-slate-500, html.dark .text-gray-500 { color: var(--text-2); }
        html.dark .text-slate-400, html.dark .text-gray-400 { color: var(--text-3); }
        html.dark .text-gray-600, html.dark .text-gray-700 { color: var(--text-2); }

        /* Borders & dividers */
        html.dark .border-gray-100, html.dark .border-gray-200, html.dark .border-slate-200 { border-color: var(--border); }
        html.dark .border-gray-300 { border-color: var(--border-strong); }
        html.dark .divide-gray-100 > :not([hidden]) ~ :not([hidden]) { border-color: var(--border); }

        /* Accent tints */
        html.dark .bg-brand-50, html.dark .bg-brand-100 { background-color: var(--tint-accent-bg); }
        html.dark .border-brand-200, html.dark .border-brand-300 { border-color: var(--tint-accent-bd); }
        html.dark .text-brand-700, html.dark .text-brand-800, html.dark .text-brand-900 { color: var(--tint-accent-fg); }
        html.dark .text-brand-600 { color: #60a5fa; }
        html.dark .bg-brand-600 { background-color: var(--accent); }
        html.dark .bg-brand-700 { background-color: var(--accent-hover); }
        html.dark .text-brand-300 { color: #93c5fd; }
        html.dark .text-brand-400 { color: #60a5fa; }

        /* Status tints */
        html.dark .bg-blue-50, html.dark .bg-blue-100 { background-color: var(--tint-info-bg); }
        html.dark .text-blue-600, html.dark .text-blue-700, html.dark .text-blue-800 { color: var(--tint-info-fg); }
        html.dark .border-blue-200, html.dark .border-blue-300 { border-color: var(--tint-info-bd); }

        html.dark .bg-amber-50, html.dark .bg-amber-100 { background-color: var(--tint-warn-bg); }
        html.dark .text-amber-600, html.dark .text-amber-700, html.dark .text-amber-800, html.dark .text-amber-900 { color: var(--tint-warn-fg); }
        html.dark .border-amber-200, html.dark .border-amber-300 { border-color: var(--tint-warn-bd); }

        html.dark .bg-red-50 { background-color: var(--tint-danger-bg); }
        html.dark .text-red-600, html.dark .text-red-700, html.dark .text-red-800 { color: var(--tint-danger-fg); }
        html.dark .border-red-200, html.dark .border-red-300 { border-color: var(--tint-danger-bd); }
        html.dark .ring-red-200 { --tw-ring-color: var(--tint-danger-bd); }

        html.dark .bg-emerald-50, html.dark .bg-green-50 { background-color: var(--tint-success-bg); }
        html.dark .text-emerald-600, html.dark .text-emerald-700, html.dark .text-green-600, html.dark .text-green-700 { color: var(--tint-success-fg); }
        html.dark .border-emerald-200, html.dark .border-green-200 { border-color: var(--tint-success-bd); }

        html.dark .bg-purple-50 { background-color: var(--tint-purple-bg); }
        html.dark .text-purple-600, html.dark .text-purple-700 { color: var(--tint-purple-fg); }
        html.dark .border-purple-100, html.dark .border-purple-200 { border-color: var(--tint-purple-bd); }

        /* Hover / interactive variants of the above */
        html.dark .hover\:bg-gray-50:hover { background-color: var(--surface-2); }
        html.dark .hover\:bg-gray-100:hover { background-color: var(--surface-3); }
        html.dark .hover\:bg-white:hover { background-color: var(--surface); }
        html.dark .hover\:bg-brand-50:hover { background-color: var(--tint-accent-bg); }
        html.dark .hover\:text-gray-900:hover, html.dark .hover\:text-slate-900:hover { color: var(--text); }
        html.dark .hover\:text-slate-700:hover, html.dark .hover\:text-slate-600:hover, html.dark .hover\:text-slate-500:hover { color: var(--text-2); }
        html.dark .hover\:text-brand-700:hover, html.dark .group:hover .group-hover\:text-brand-700 { color: var(--tint-accent-fg); }
        html.dark .hover\:border-gray-300:hover, html.dark .hover\:border-gray-200:hover { border-color: var(--border-strong); }

        /* Opacity variants & one-off rings */
        html.dark .text-brand-700\/80 { color: rgba(147,197,253,.9); }
        html.dark .hover\:text-brand-800:hover, html.dark .hover\:text-brand-600:hover { color: #93c5fd; }
        html.dark .text-amber-700\/80 { color: rgba(253,193,88,.9); }
        html.dark .border-gray-200\/60 { border-color: rgba(37,42,53,.85); }
        html.dark .border-brand-100\/80 { border-color: rgba(30,75,143,.85); }
        html.dark .bg-brand-50\/60 { background-color: rgba(18,41,92,.7); }
        html.dark .border-white { border-color: var(--surface); }
    </style>
</head>
<body class="min-h-screen font-sans antialiased">
<!-- Ambient fluid background -->
<div class="liquid-layer" aria-hidden="true">
    <span class="liquid-blob liquid-blob-a"></span>
    <span class="liquid-blob liquid-blob-b"></span>
    <span class="liquid-blob liquid-blob-c"></span>
</div>
<?php if (!$hideNav): ?>
    <header class="sticky top-0 z-40 border-b border-gray-200 bg-white/90 backdrop-blur">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
            <a href="<?= e(app_url('index.php')) ?>" class="group flex shrink-0 items-center gap-2.5">
                <?= buddy_mark('h-9 w-9 shrink-0 transition-transform group-hover:scale-105') ?>
                <span class="leading-none">
                    <span class="block font-display text-[1.02rem] font-bold tracking-tight text-gray-900"><?= e($platformName) ?></span>
                    <span class="mt-0.5 block text-[9.5px] font-semibold uppercase tracking-[0.2em] text-slate-400">AI sales buddy</span>
                </span>
            </a>

            <nav class="hidden items-center gap-1 text-sm md:flex">
                <?php
                /* Only Marketplace carries an active state; the anchor links never highlight. */
                $navLinks = [
                    'Marketplace'   => ['shop/marketplace.php', 'marketplace.php'],
                    'How it works'  => ['index.php#how', ''],
                    'Pricing'       => ['index.php#pricing', ''],
                    'For merchants' => ['index.php#sell', ''],
                ];
                foreach ($navLinks as $label => [$href, $match]): ?>
                    <a href="<?= e(app_url($href)) ?>"
                       class="rounded-lg px-3 py-2 font-medium transition <?= $navPath === $match ? 'bg-brand-50 text-brand-800' : 'text-slate-500 hover:bg-gray-100 hover:text-gray-900' ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </nav>

            <div class="flex items-center gap-2">
                <button type="button" data-theme-toggle onclick="toggleTheme()" aria-label="Switch to dark mode" class="icon-btn">
                    <?= svg_icon('moon', 'ti-moon h-[18px] w-[18px]') ?>
                    <?= svg_icon('sun', 'ti-sun h-[18px] w-[18px]') ?>
                </button>
                <?php if ($navAdmin !== null): ?>
                    <a href="<?= e(app_url('admin/index.php')) ?>" class="btn-secondary hidden !px-3 !py-2 text-xs sm:inline-flex">
                        <?= svg_icon('shield', 'h-4 w-4') ?> Admin
                    </a>
                <?php endif; ?>
                <?php if ($navVendor !== null): ?>
                    <a href="<?= e(store_url($navVendor)) ?>" target="_blank" class="btn-secondary hidden !px-3 !py-2 text-xs sm:inline-flex">View store</a>
                    <a href="<?= e(app_url('user/index.php')) ?>" class="btn-primary !px-3 !py-2 text-xs">
                        <?= svg_icon('store', 'h-4 w-4') ?> Dashboard
                    </a>
                <?php else: ?>
                    <a href="<?= e(app_url('auth/login.php')) ?>" class="btn-secondary !px-3 !py-2 text-xs sm:!px-4 sm:!py-2.5 sm:text-sm">Sign in</a>
                    <a href="<?= e(app_url('auth/register.php')) ?>" class="btn-primary hidden !px-4 !py-2.5 sm:inline-flex">
                        Start selling <?= svg_icon('arrow-right', 'h-4 w-4') ?>
                    </a>
                <?php endif; ?>
            </div>

            <button type="button" data-drawer-open="public-nav" aria-label="Open menu"
                    class="btn-secondary !p-2 md:hidden">
                <?= svg_icon('menu', 'h-5 w-5') ?>
            </button>
        </div>
    </header>

    <!-- Mobile drawer -->
    <div data-drawer="public-nav" class="fixed inset-0 z-50 hidden">
        <div class="absolute inset-0 bg-gray-900/50 backdrop-blur-sm" data-drawer-close></div>
        <div class="absolute right-0 top-0 flex h-full w-[84%] max-w-sm flex-col bg-white shadow-2xl">
            <div class="flex h-16 items-center justify-between border-b border-gray-200 px-5">
                <span class="flex items-center gap-2.5">
                    <?= buddy_mark('h-8 w-8 shrink-0') ?>
                    <span class="font-display text-sm font-bold text-gray-900"><?= e($platformName) ?></span>
                </span>
                <button type="button" data-drawer-close aria-label="Close menu" class="btn-secondary !p-2">✕</button>
            </div>
            <nav class="flex-1 overflow-y-auto px-3 py-4">
                <?php foreach ($navLinks as $label => [$href, $match]): ?>
                    <a href="<?= e(app_url($href)) ?>"
                       class="flex items-center justify-between rounded-xl px-4 py-3 text-[15px] font-medium transition <?= $navPath === $match ? 'bg-brand-50 text-brand-800' : 'text-slate-600 hover:bg-gray-50 hover:text-gray-900' ?>">
                        <?= e($label) ?>
                        <span class="text-slate-300"><?= svg_icon('arrow-right', 'h-4 w-4') ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>
            <div class="border-t border-gray-200 p-4">
                <?php if ($navVendor !== null): ?>
                    <a href="<?= e(app_url('user/index.php')) ?>" class="btn-primary w-full"><?= svg_icon('store', 'h-4 w-4') ?> Merchant dashboard</a>
                    <a href="<?= e(store_url($navVendor)) ?>" target="_blank" class="btn-secondary mt-2 w-full">View my store</a>
                <?php elseif ($navAdmin !== null): ?>
                    <a href="<?= e(app_url('admin/index.php')) ?>" class="btn-primary w-full"><?= svg_icon('shield', 'h-4 w-4') ?> Admin console</a>
                    <a href="<?= e(app_url('auth/register.php')) ?>" class="btn-secondary mt-2 w-full">Open a store</a>
                <?php else: ?>
                    <a href="<?= e(app_url('auth/register.php')) ?>" class="btn-primary w-full">Start selling free</a>
                    <a href="<?= e(app_url('auth/login.php')) ?>" class="btn-secondary mt-2 w-full">Merchant sign in</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php $__flashes = flashes(); ?>
<?php if ($__flashes !== []): ?>
    <div id="flash-stack" class="fixed right-4 top-20 z-[60] flex w-[min(92vw,380px)] flex-col gap-2">
        <?php foreach ($__flashes as $__flash): ?>
            <?php
            $__tone = match ($__flash['type'] ?? 'info') {
                'success' => 'flash-success',
                'error'   => 'flash-error',
                default   => 'flash-info',
            };
            ?>
            <div class="flash-item flash <?= $__tone ?>">
                <span class="mt-0.5 shrink-0"><?= svg_icon(($__flash['type'] ?? '') === 'success' ? 'check' : (($__flash['type'] ?? '') === 'error' ? 'bolt' : 'sparkles'), 'h-4 w-4') ?></span>
                <p><?= e((string) ($__flash['message'] ?? '')) ?></p>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>