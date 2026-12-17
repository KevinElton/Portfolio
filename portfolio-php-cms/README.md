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

## Portfolio API and Postman

The PHP app exposes a versioned JSON API. Import [`postman/Kevin-Librero-Portfolio-API.postman_collection.json`](postman/Kevin-Librero-Portfolio-API.postman_collection.json) into Postman. Start the local PHP server as above, keep `baseUrl` set to `http://127.0.0.1:8000`, then enter the CMS username and password in the collection variables for the CMS requests.

| Method | Endpoint | Access | Purpose |
| --- | --- | --- | --- |
| GET | `/api/v1/health` | Public | API and storage status |
| GET | `/api/v1/site` | Public | Public site and contact details |
| GET | `/api/v1/projects` | Public | Published projects |
| GET | `/api/v1/projects/{slug}` | Public | One published project |
| GET | `/api/v1/admin/projects` | CMS Basic Auth | All projects, including drafts |
| POST | `/api/v1/admin/projects` | CMS Basic Auth | Create a draft project |
| GET | `/api/v1/admin/projects/{slug}` | CMS Basic Auth | Read a project or draft |
| PATCH | `/api/v1/admin/projects/{slug}` | CMS Basic Auth | Update project fields |
| DELETE | `/api/v1/admin/projects/{slug}` | CMS Basic Auth | Delete a project |

CMS API requests use HTTP Basic Auth with `CMS_USERNAME` and `CMS_PASSWORD`. Create requests require a JSON `title`; new projects default to unpublished drafts. Slugs are unique. Errors use HTTP status codes and a JSON `error.code` / `error.message` object. The collection walks through creating, reading, updating, and deleting a sample draft. Do not publish the CMS password in Postman exports or screenshots.

For a hosted Postman run, set `baseUrl` to `https://kevin-librero-portfolio.vercel.app`. Hosted API reads and writes require the Vercel Supabase environment variables and database access to be configured; local Postman requests use `data/content.json`.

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
