# Kevin Librero Portfolio

A responsive portfolio and working CMS built with PHP and handwritten CSS. It has no Node.js runtime, Tailwind, JavaScript, or UI framework. Project cards open PHP-rendered case study pages; the mobile menu, transitions, hover feedback, and scroll reveals use native HTML and CSS.

## Run locally

Requirements: PHP 8.0+ with cURL, fileinfo, and mbstring extensions enabled.

1. Copy `.env.example` to `.env` and set `CMS_PASSWORD` and a long, random `CMS_SESSION_SECRET`.
2. From this folder, run `php -S 127.0.0.1:8000 -t public router.php`.
3. Open `http://127.0.0.1:8000` for the portfolio and `/admin` for the CMS.

Local mode uses `data/content.json` for portfolio content and `public/uploads/` for uploaded images. The JSON file is initialized from `data/content.example.json` the first time it is needed.

## CMS

Sign in at `/admin`. Add, edit, publish, unpublish, reorder, and delete projects; edit site text and contact links; upload the portrait and project images; and preview projects before publishing. Unpublished projects are hidden from visitors but can be previewed while signed in. Blank contact fields stay hidden on the public page.

The CMS uses regular PHP form submissions, password verification, signed HttpOnly cookies, and a signed form token. Never put server credentials in public files.

## Supabase-backed Vercel deployment

The site runs as a PHP container with FrankenPHP and uses Supabase REST/Storage APIs for persistent content and images. This keeps application code in PHP and the interface in CSS. Vercel's current PHP deployment guidance uses Docker containers rather than its archived community PHP adapter.

1. Create a Supabase project.
2. In Supabase SQL Editor, run [`scripts/setup-supabase.sql`](scripts/setup-supabase.sql).
3. Put `SUPABASE_URL` and `SUPABASE_SERVICE_ROLE_KEY` in your local `.env`, then run `php scripts/seed-supabase.php`. This creates or replaces the singleton row with the supplied starter content. The `portfolio-uploads` storage bucket is created by the setup SQL.
4. Add these **Production** environment variables in Vercel: `SUPABASE_URL`, `SUPABASE_SERVICE_ROLE_KEY`, `CMS_USERNAME` (optional; defaults to `admin`), `CMS_PASSWORD`, and `CMS_SESSION_SECRET` (at least 32 random characters). Keep the secret key and CMS credentials private.
5. Link this folder to the Vercel project, set its framework preset to **Container**, add the production environment variables above, and deploy. Vercel builds `Dockerfile.vercel`; FrankenPHP serves `public/index.php` and `public/styles.css`.

Supabase persists portfolio content and uploaded images across deployments. Local mode instead saves content and images on disk. For local development, run PHP's built-in server using the command above; Node.js is not needed to run the portfolio itself.

## Design reference

The layout takes inspiration from the supplied portfolio reference's section hierarchy and clean, structured presentation. The design uses an original solid navy palette with cool blue and muted warm accents. It does not reuse the reference's copy, images, source code, or exact design assets.
