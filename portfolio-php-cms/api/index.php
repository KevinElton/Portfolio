<?php
declare(strict_types=1);

/* Kevin Librero portfolio front controller. PHP + CSS only; no browser scripts. */
const ROOT_DIR = __DIR__ . '/..';
const DATA_FILE = ROOT_DIR . '/data/content.json';

function env_value(string $key, string $fallback = ''): string {
    $value = getenv($key);
    if ($value !== false && $value !== '') return (string)$value;
    if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') return (string)$_SERVER[$key];
    return $fallback;
}

function local_env(): void {
    if (getenv('VERCEL')) return;
    $file = ROOT_DIR . '/.env';
    if (!is_file($file)) return;
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key); $value = trim(trim($value), "\"'");
        if ($key !== '' && getenv($key) === false) putenv($key . '=' . $value);
    }
}

function h(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function redirect_to(string $url): never { header('Location: ' . $url, true, 303); exit; }
function remote_mode(): bool { return env_value('VERCEL') !== ''; }

function starter_content(): array {
    $example = ROOT_DIR . '/data/content.example.json';
    $data = is_file($example) ? json_decode((string)file_get_contents($example), true) : null;
    if (!is_array($data)) throw new RuntimeException('Starter portfolio content is missing.');
    return $data;
}

function supabase_request(string $path, string $method = 'GET', ?array $payload = null, ?string $raw = null, string $mime = 'application/json'): array {
    $base = rtrim(env_value('SUPABASE_URL'), '/');
    $key = env_value('SUPABASE_SERVICE_ROLE_KEY');
    if ($base === '' || $key === '') throw new RuntimeException('Supabase is not configured for this deployment.');
    $ch = curl_init($base . $path);
    $headers = ['apikey: ' . $key, 'Authorization: Bearer ' . $key];
    if ($payload !== null) { $raw = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); $mime = 'application/json'; }
    if ($raw !== null) $headers[] = 'Content-Type: ' . $mime;
    if ($method === 'POST' && str_contains($path, '/rest/v1/')) $headers[] = 'Prefer: resolution=merge-duplicates,return=minimal';
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 15]);
    if ($raw !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $raw);
    $body = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $error = curl_error($ch); curl_close($ch);
    if ($body === false || $status < 200 || $status >= 300) throw new RuntimeException('Portfolio storage request failed' . ($status ? ' (' . $status . ')' : '') . ($error ? '.' : '.'));
    $decoded = json_decode((string)$body, true);
    return is_array($decoded) ? $decoded : [];
}

function get_content(): array {
    if (remote_mode()) {
        $rows = supabase_request('/rest/v1/portfolio_content?id=eq.main&select=content');
        if (!isset($rows[0]['content']) || !is_array($rows[0]['content'])) return starter_content();
        return $rows[0]['content'];
    }
    if (!is_file(DATA_FILE)) {
        if (!is_dir(dirname(DATA_FILE))) mkdir(dirname(DATA_FILE), 0775, true);
        copy(ROOT_DIR . '/data/content.example.json', DATA_FILE);
    }
    $data = json_decode((string)file_get_contents(DATA_FILE), true);
    if (!is_array($data)) throw new RuntimeException('Portfolio content could not be read.');
    return $data;
}

function save_content(array $content): void {
    if (remote_mode()) {
        supabase_request('/rest/v1/portfolio_content?on_conflict=id', 'POST', ['id' => 'main', 'content' => $content, 'updated_at' => gmdate('c')]);
        return;
    }
    $json = json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || file_put_contents(DATA_FILE, $json . "\n", LOCK_EX) === false) throw new RuntimeException('Could not save portfolio content.');
}

function signed_secret(): string { return env_value('CMS_SESSION_SECRET'); }
function session_expiry(): ?string {
    $token = $_COOKIE['kl_session'] ?? '';
    if ($token === '' || signed_secret() === '') return null;
    $parts = explode('.', $token, 2);
    if (count($parts) !== 2 || !ctype_digit($parts[0]) || (int)$parts[0] < time()) return null;
    $expected = hash_hmac('sha256', $parts[0], signed_secret());
    return hash_equals($expected, $parts[1]) ? $parts[0] : null;
}
function is_admin(): bool { return session_expiry() !== null; }
function csrf_token(): string {
    $expiry = session_expiry();
    return $expiry ? hash_hmac('sha256', 'portfolio-csrf|' . $expiry, signed_secret()) : '';
}
function verify_csrf(): bool {
    $provided = (string)($_POST['csrf'] ?? '');
    return $provided !== '' && csrf_token() !== '' && hash_equals(csrf_token(), $provided);
}
function input_string(array $source, string $key, int $limit = 5000): string {
    $value = trim((string)($source[$key] ?? ''));
    return mb_substr($value, 0, $limit, 'UTF-8');
}
function clean_slug(string $slug): string {
    $slug = strtolower(trim($slug));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    return trim($slug, '-');
}
function site_defaults(array $site): array {
    return array_merge(['name'=>'Kevin Librero','metaTitle'=>'Kevin Librero — Selected Work','metaDescription'=>'Selected digital projects by Kevin Librero.','eyebrow'=>'Independent portfolio · Selected work','headline'=>'Digital work, made with intent.','intro'=>'A collection of systems and experiences built to make everyday work flow better.','email'=>'','phone'=>'','about'=>'','portrait'=>'','portraitAlt'=>'','socials'=>[]], $site);
}
function upload_image(string $field): ?string {
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    $file = $_FILES[$field];
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || (int)$file['size'] > 5 * 1024 * 1024) throw new RuntimeException('Choose an image smaller than 5 MB.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $types = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
    if (!isset($types[$mime])) throw new RuntimeException('Upload a JPG, PNG, WebP, or GIF image.');
    $filename = bin2hex(random_bytes(10)) . '.' . $types[$mime];
    if (remote_mode()) {
        supabase_request('/storage/v1/object/portfolio-uploads/' . $filename, 'POST', null, (string)file_get_contents($file['tmp_name']), $mime);
        return rtrim(env_value('SUPABASE_URL'), '/') . '/storage/v1/object/public/portfolio-uploads/' . $filename;
    }
    $dir = ROOT_DIR . '/public/uploads';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) throw new RuntimeException('The image could not be saved.');
    return '/uploads/' . $filename;
}
function form_action(): string { return '/admin'; }
function current_page(string $route): string {
    if (isset($_GET['route'])) return (string)$_GET['route'];
    $path = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
    if ($path === '/admin' || $path === '/admin/') return 'admin';
    if (str_starts_with($path, '/project/')) { $_GET['slug'] = basename($path); return 'project'; }
    return $route;
}
function css_head(string $title, string $description = ''): void {
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#0b1c2c"><meta name="description" content="' . h($description) . '"><title>' . h($title) . '</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="/styles.css?v=21"><link rel="stylesheet" href="/admin.css?v=21"><link rel="stylesheet" href="/portfolio-fixes.css?v=1"></head>';
}
function site_header(): void {
    echo '<header class="site-header"><a class="brand" href="/" aria-label="Kevin Librero home">KL<span class="brand-dot">.</span></a><details class="mobile-nav"><summary aria-label="Open navigation"><span></span><span></span></summary><nav class="main-nav" aria-label="Main navigation"><a href="/#about">About</a><a href="/#work">Projects</a><a class="nav-contact" href="/#contact">Contact <span class="arrow">↗</span></a></nav></details><nav class="main-nav desktop-nav" aria-label="Main navigation"><a href="/#about">About</a><a href="/#work">Projects</a><a class="nav-contact" href="/#contact">Contact <span class="arrow">↗</span></a></nav></header>';
}
function project_card(array $p, int $i): void {
    $slug = clean_slug((string)($p['slug'] ?? $p['id'] ?? 'project'));
    $title = (string)($p['title'] ?? 'Untitled project');
    $mark = strtoupper(substr(preg_replace('/[^a-z0-9]/i', '', $title) ?: 'KL', 0, 2));
    $tools = array_values(array_filter(array_map('trim', explode(',', (string)($p['tools'] ?? '')))));
    $image = (string)($p['image'] ?? '');
    $imageAlt = (string)($p['imageAlt'] ?? '');
    $art = $image
        ? '<img class="project-art-image" src="' . h($image) . '" alt="" loading="lazy">'
        : '<span class="project-art-mark">' . h($mark) . '</span><span class="project-art-title">' . h($title) . '</span><span class="project-art-orbit"></span>';
    echo '<a class="project-card reveal ' . (!empty($p['featured']) ? 'project-card-featured' : '') . '" href="/project/' . h($slug) . '" id="project-' . h($slug) . '"><div class="project-card-top"><span class="project-number">' . sprintf('%02d', $i + 1) . ' / 03</span><span class="project-category">' . h($p['category'] ?? 'Selected project') . '</span><span class="project-arrow" aria-hidden="true">↗</span></div><div class="project-art ' . ($image ? 'has-image' : '') . '" aria-hidden="true"><span class="project-art-kicker">KEVIN LIBRERO <i>·</i> PROJECT ' . sprintf('%02d', $i + 1) . '</span>' . $art . '</div><div class="project-card-copy">' . (!empty($p['featured']) ? '<span class="project-badge">FEATURED PROJECT <i>✳</i></span>' : '') . '<h3 class="project-title">' . h($title) . '</h3><p class="project-summary">' . h($p['summary'] ?? '') . '</p>' . ($tools ? '<div class="project-tech-tags">' . implode('', array_map(fn($tool) => '<span class="tech-tag">' . h($tool) . '</span>', array_slice($tools, 0, 4))) . '</div>' : '') . '<span class="project-action">VIEW CASE STUDY <i>↗</i></span></div></a>';
}
function render_home(array $content): void {
    $site = site_defaults($content['site'] ?? []);
    $projects = array_values(array_filter($content['projects'] ?? [], fn($p) => !empty($p['published'])));
    usort($projects, fn($a,$b) => ((int)!empty($b['featured'])) <=> ((int)!empty($a['featured'])));
    css_head((string)$site['metaTitle'], (string)$site['metaDescription']);
    echo '<body class="portfolio-page">'; site_header();
    echo '<main id="top"><section class="hero section-wrap" aria-labelledby="hero-title"><div class="hero-content"><p class="hero-greeting">Hello, I’m</p><h1 id="hero-title" class="hero-title">Kevin<br><span>Trazie C. Librero</span></h1><p class="hero-role">SYSTEMS <i>·</i> DIGITAL EXPERIENCES <i>·</i> IDEAS</p><p class="hero-intro">' . h($site['intro']) . '</p><div class="hero-actions"><a class="button button-primary" href="#work">Explore my work <span>↘</span></a><a class="button button-quiet" href="#contact">Get in touch <span>↗</span></a></div></div><div class="hero-base"><span>PORTFOLIO <i> / </i> ' . date('Y') . '</span><a href="#work">SCROLL TO EXPLORE <span>↓</span></a><span>SELECTED WORK</span></div><span class="hero-index" aria-hidden="true">KL<span>.</span></span></section>';
    echo '<section class="work-section section-wrap" id="work" aria-labelledby="work-title"><div class="section-heading reveal"><div><span class="section-kicker">01 <i>/</i> SELECTED WORK</span><h2 id="work-title">A few things<br><em>I’ve built.</em></h2></div><p class="section-intro">A small collection of systems and digital projects, made with care and clear intent.</p></div><div class="project-list">';
    if (!$projects) echo '<p class="empty-project">Projects will appear here soon.</p>';
    foreach ($projects as $index => $project) project_card($project, $index);
    echo '</div><div class="work-end reveal"><span>END OF SELECTED WORK</span><span class="end-mark">✳</span><span>' . sprintf('%02d', count($projects)) . ' PROJECTS</span></div></section>';
    echo '<section class="about-section section-wrap" id="about" aria-labelledby="about-title"><div class="about-top reveal"><span class="section-kicker">02 — ABOUT</span><span class="about-index">[KL / PORTFOLIO]</span></div><div class="about-grid"><div class="portrait-frame reveal">';
    if (!empty($site['portrait'])) echo '<img id="portrait-image" src="' . h($site['portrait']) . '" alt="' . h($site['portraitAlt']) . '">'; else echo '<div class="portrait-placeholder"><span class="placeholder-initials">KL</span><span>PORTRAIT<br>COMING SOON</span><span class="placeholder-cross">＋</span></div>';
    echo '<span class="portrait-caption">KEVIN TRAZIE C. LIBRERO</span></div><div class="about-copy reveal"><h2 id="about-title">A little about<br><em>the work.</em></h2><p>' . nl2br(h($site['about'])) . '</p><div class="about-foot"><span>THE PERSON, NOT JUST THE PIXELS</span><span>↓</span></div></div></div></section>';
    $links = [];
    if ($site['email'] !== '') $links[] = '<a class="contact-link" href="mailto:' . h($site['email']) . '">' . h($site['email']) . ' <span class="arrow">↗</span></a>';
    if ($site['phone'] !== '') $links[] = '<a class="contact-link" href="tel:' . h(preg_replace('/[^\d+]/', '', $site['phone'])) . '">' . h($site['phone']) . ' <span class="arrow">↗</span></a>';
    foreach (($site['socials'] ?? []) as $social) if (!empty($social['label']) && !empty($social['url'])) $links[] = '<a class="contact-link" href="' . h($social['url']) . '" rel="noopener noreferrer">' . h($social['label']) . ' <span class="arrow">↗</span></a>';
    echo '<section class="contact-section section-wrap" id="contact"><span class="section-kicker">03 <i>/</i> CONTACT</span><div class="contact-panel reveal"><div><span class="contact-stamp">LET’S TALK</span><h2 class="contact-title">Have a project<br><em>in mind?</em></h2><p>For a conversation or to ask about a project, reach out.</p></div><div id="contact-links">' . ($links ? implode('', $links) : '<span class="contact-empty">Contact details coming soon</span>') . '</div></div></section></main><footer class="site-footer section-wrap"><a class="footer-brand" href="#top">KEVIN TRAZIE C. LIBRERO<span>.</span></a><span>MADE WITH INTENT <i>✳</i></span><div class="footer-links"><a href="#top">BACK TO TOP ↑</a><a href="/admin">CMS ↗</a></div></footer></body></html>';
}
function render_project(array $content, string $slug): void {
    $site = site_defaults($content['site'] ?? []); $project = null; $index = 0;
    foreach (($content['projects'] ?? []) as $i => $p) if (clean_slug((string)($p['slug'] ?? $p['id'] ?? '')) === clean_slug($slug) && (!empty($p['published']) || is_admin())) { $project = $p; $index = $i; break; }
    if (!$project) { http_response_code(404); render_home($content); return; }
    css_head((string)$project['title'] . ' — ' . $site['name'], (string)($project['summary'] ?? ''));
    echo '<body class="portfolio-page">'; site_header(); $title = (string)$project['title']; $mark = strtoupper(substr(preg_replace('/[^a-z0-9]/i', '', $title) ?: 'KL', 0, 2));
    echo '<main class="project-detail-page section-wrap"><a class="back-link" href="/#work">← Back to selected work</a><article class="case-study"><header class="case-hero"><div class="case-hero-top"><span>SELECTED PROJECT <i> / </i> ' . sprintf('%02d', $index + 1) . '</span><span>' . h($project['category'] ?? 'PROJECT') . '</span></div><div class="case-hero-lockup"><span class="case-hero-mark"><b>' . h($mark) . '</b><i>↗</i></span><span class="case-hero-label">' . h($project['category'] ?? 'PROJECT') . '</span></div><h1>' . h($title) . '</h1><p class="case-lede">' . h($project['summary'] ?? '') . '</p><div class="case-hero-bottom"><span>KEVIN LIBRERO <i>·</i> PROJECT NOTES</span><span>PROJECT DETAIL</span></div></header><div class="case-content"><section class="case-overview"><span class="case-section-label">01 <i>/</i> OVERVIEW</span><div><h2>The project</h2><p>' . nl2br(h($project['description'] ?: ($project['summary'] ?? 'Project details will be added soon.'))) . '</p></div></section>';
    if (!empty($project['image'])) echo '<figure class="case-image"><img src="' . h($project['image']) . '" alt="' . h($project['imageAlt'] ?: $title) . '"><figcaption>' . h($project['imageAlt'] ?: $title) . '</figcaption></figure>';
    $facts = [['My role',$project['role'] ?? ''],['Timeline',$project['timeline'] ?? ''],['Tools & technologies',$project['tools'] ?? ''],['Outcome',$project['outcomes'] ?? '']];
    $facts = array_filter($facts, fn($f) => trim((string)$f[1]) !== '');
    if ($facts) { echo '<section class="case-details"><span class="case-section-label">02 <i>/</i> PROJECT DETAILS</span><div class="case-facts">'; foreach ($facts as [$label,$value]) echo '<div class="case-fact"><span>' . h($label) . '</span><p>' . nl2br(h($value)) . '</p></div>'; echo '</div></section>'; }
    $url = trim((string)($project['link'] ?? ''));
    echo '<footer class="case-footer"><span>END OF PROJECT <i>✳</i></span>' . ($url && filter_var($url,FILTER_VALIDATE_URL) ? '<a class="case-project-link" href="' . h($url) . '" target="_blank" rel="noopener noreferrer">' . (str_contains($url,'github.com') ? 'VIEW GITHUB REPOSITORY' : 'VISIT PROJECT') . ' <span>↗</span></a>' : '<a class="case-project-link" href="/admin">EDIT PROJECT DETAILS <span>↗</span></a>') . '</footer></div></article></main><footer class="site-footer section-wrap"><a class="footer-brand" href="/">KEVIN LIBRERO<span>.</span></a><span>MADE WITH INTENT ✳</span><div class="footer-links"><a href="/#work">ALL PROJECTS</a><a href="/admin">CMS ↗</a></div></footer></body></html>';
}

function render_login(string $message = ''): void {
    css_head('Portfolio CMS — Kevin Librero');
    echo '<body class="cms-page"><header class="cms-header"><a class="brand" href="/">KL<span class="brand-dot">.</span></a><span class="cms-title">PORTFOLIO CMS <i> / </i> KEVIN LIBRERO</span><a class="cms-view" href="/">VIEW SITE ↗</a></header><main class="cms-main"><section class="login-card"><span class="section-kicker">PRIVATE AREA · CMS</span><h1>Welcome<br><em>back.</em></h1><p>Sign in to update your portfolio and selected work.</p>' . ($message ? '<p class="form-message" role="status">' . h($message) . '</p>' : '') . '<form method="post" action="/admin" class="php-form"><input type="hidden" name="action" value="login"><label>Username<input name="username" autocomplete="username" value="admin" required></label><label>Password<input name="password" type="password" autocomplete="current-password" required></label><button class="cms-button primary" type="submit">Sign in <span>↗</span></button></form></section></main></body></html>';
}

function render_admin(array $content, string $tab, ?string $selectedId, string $notice = ''): void {
    $site = site_defaults($content['site'] ?? []); $projects = array_values($content['projects'] ?? []);
    $selected = null; foreach ($projects as $p) if (($p['id'] ?? '') === $selectedId) { $selected = $p; break; }
    if (!$selected && $tab === 'projects' && $projects) { $selected = $projects[0]; $selectedId = $selected['id']; }
    css_head('Portfolio CMS — Kevin Librero');
    echo '<body class="cms-page"><header class="cms-header"><a class="brand" href="/">KL<span class="brand-dot">.</span></a><span class="cms-title">PORTFOLIO CMS <i> / </i> KEVIN LIBRERO</span><a class="cms-view" href="/" target="_blank">VIEW SITE ↗</a></header><main class="cms-main editor-view"><aside class="cms-sidebar"><div class="sidebar-brand"><span class="sidebar-logo">KL<span>.</span></span><span class="sidebar-brand-copy"><strong>Portfolio CMS</strong><small>KEVIN LIBRERO</small></span><span class="sidebar-status"></span></div><div class="sidebar-label">WORKSPACE</div><nav class="sidebar-nav"><a class="cms-tab ' . ($tab==='projects'?'active':'') . '" href="/admin?tab=projects">▤ Projects <b>' . count($projects) . '</b></a><a class="cms-tab ' . ($tab==='site'?'active':'') . '" href="/admin?tab=site">◉ About &amp; site settings</a></nav><div class="sidebar-section-head"><span>PROJECTS</span><span class="sidebar-section-rule"></span></div><div class="sidebar-projects">';
    foreach ($projects as $i => $p) echo '<a class="sidebar-project ' . (($p['id'] ?? '') === $selectedId ? 'active' : '') . '" href="/admin?tab=projects&amp;id=' . rawurlencode((string)$p['id']) . '"><span>' . sprintf('%02d',$i+1) . '</span>' . h($p['title'] ?? 'Untitled') . (!empty($p['published']) ? '' : '<small>Draft</small>') . '</a>';
    echo '</div><form method="post" action="/admin"><input type="hidden" name="action" value="new"><button class="cms-button outline full">＋ New project</button></form><section class="sidebar-overview"><div class="overview-heading"><span>↗</span> PORTFOLIO OVERVIEW</div><div class="overview-stats"><div><strong>' . count(array_filter($projects,fn($p)=>!empty($p['published']))) . '</strong><span>Published</span></div><div><strong>' . count(array_filter($projects,fn($p)=>empty($p['published']))) . '</strong><span>Drafts</span></div></div></section><div class="sidebar-footer"><div class="sidebar-footer-note">CMS workspace</div><details class="logout-confirm"><summary class="logout-button">↗ Sign out</summary><div class="logout-backdrop"><section class="logout-dialog" role="dialog" aria-labelledby="logout-title"><span class="logout-icon" aria-hidden="true">↗</span><span class="section-kicker">CMS SESSION</span><h2 id="logout-title">Sign out?</h2><p>Are you sure you want to log out of your portfolio workspace?</p><div class="logout-actions"><a class="logout-cancel" href="/admin">Stay signed in</a><form method="post" action="/admin"><input type="hidden" name="action" value="logout"><input type="hidden" name="csrf" value="' . h(csrf_token()) . '"><button class="logout-confirm-button" type="submit">Yes, sign out <span>↗</span></button></form></div></section></div></details></div></aside><section class="editor-main"><div class="editor-top"><div><span class="section-kicker">PORTFOLIO CONTENT</span><h1>' . ($tab === 'site' ? 'About & site settings' : 'Projects') . '</h1></div><div class="editor-actions"><span class="save-state">' . ($notice ? h($notice) : 'All changes saved') . '</span></div></div>';
    if ($notice) echo '<p class="editor-message" role="status">' . h($notice) . '</p>';
    if ($tab === 'site') {
        echo '<form method="post" action="/admin" enctype="multipart/form-data" class="cms-form php-form"><input type="hidden" name="action" value="save-site"><input type="hidden" name="csrf" value="' . h(csrf_token()) . '"><div class="form-titleline"><div><span class="section-kicker">PERSONAL DETAILS</span><h2>About &amp; site settings</h2></div><button class="cms-button primary">Save changes <span>↗</span></button></div><div class="form-grid">';
        $fields = [['name','Name',$site['name']],['eyebrow','Hero eyebrow',$site['eyebrow']],['metaTitle','Page title',$site['metaTitle']],['metaDescription','Meta description',$site['metaDescription']],['headline','Hero introduction',$site['headline']],['intro','Short introduction',$site['intro']],['about','About text',$site['about']],['email','Email',$site['email']],['phone','Contact number',$site['phone']],['portraitAlt','Portrait alt text',$site['portraitAlt']],['portrait','Portrait image URL',$site['portrait']]];
        foreach ($fields as [$name,$label,$value]) { $long = in_array($name,['metaDescription','headline','intro','about'],true); echo '<label class="' . ($long?'span-two':'') . '">' . h($label) . ($long?'<textarea name="site['.h($name).']" rows="'.($name==='about'?4:2).'">'.h($value).'</textarea>':'<input name="site['.h($name).']" value="'.h($value).'">') . '</label>'; }
        echo '<label class="span-two">Upload portrait<input type="file" name="portrait_file" accept="image/jpeg,image/png,image/webp,image/gif"><small>JPG, PNG, WebP, GIF · max 5 MB</small></label><label class="span-two">Social links<textarea name="socials" rows="3" placeholder="Label | https://example.com">'; foreach (($site['socials'] ?? []) as $social) echo h(($social['label'] ?? '') . ' | ' . ($social['url'] ?? '')) . "\n"; echo '</textarea><small>One link per line, formatted as Label | URL</small></label></div><div class="form-bottom"><button class="cms-button primary">Save changes <span>↗</span></button></div></form>';
    } else if ($selected) {
        echo '<form method="post" action="/admin" enctype="multipart/form-data" class="cms-form php-form"><input type="hidden" name="action" value="save-project"><input type="hidden" name="csrf" value="' . h(csrf_token()) . '"><input type="hidden" name="id" value="' . h($selected['id']) . '"><div class="form-titleline"><div><span class="section-kicker">PROJECT DETAILS</span><h2>' . h($selected['title']) . '</h2></div><div class="inline-actions"><a class="cms-button outline" href="/project/' . h(clean_slug((string)($selected['slug'] ?? $selected['id']))) . '" target="_blank">Preview ↗</a><button class="cms-button primary">Save changes <span>↗</span></button></div></div><div class="form-grid">';
        $fields = [['title','Project title'],['slug','URL slug'],['summary','Short description'],['description','Full project description'],['category','Category / discipline'],['role','Your role'],['timeline','Timeline'],['tools','Tools / technologies'],['outcomes','Outcomes'],['link','Project link'],['sourceUrls','Source URLs'],['image','Image URL or uploaded path'],['imageAlt','Image alt text']];
        foreach ($fields as [$name,$label]) { $value = $selected[$name] ?? ''; if ($name==='sourceUrls' && is_array($value)) $value=implode("\n",$value); $long=in_array($name,['summary','description','outcomes','sourceUrls'],true); echo '<label class="' . ($long?'span-two':'') . '">' . h($label) . ($long?'<textarea name="project['.h($name).']" rows="'.($name==='description'?5:2).'">'.h($value).'</textarea>':'<input name="project['.h($name).']" value="'.h($value).'" '.($name==='title'?'required':'').'>') . '</label>'; }
        echo '<label class="span-two">Upload project image<input type="file" name="project_file" accept="image/jpeg,image/png,image/webp,image/gif"><small>JPG, PNG, WebP, GIF · max 5 MB</small></label><label class="check-field"><input type="checkbox" name="featured" value="1" ' . (!empty($selected['featured'])?'checked':'') . '> Feature this project</label><label class="check-field"><input type="checkbox" name="published" value="1" ' . (!empty($selected['published'])?'checked':'') . '> Published on portfolio</label></div><div class="form-bottom"><div class="move-actions"><button name="action" value="move-up" class="cms-button outline" formnovalidate>↑ Move up</button><button name="action" value="move-down" class="cms-button outline" formnovalidate>↓ Move down</button></div><button class="cms-button primary">Save changes <span>↗</span></button></div></form><form method="post" action="/admin" class="delete-project-form"><input type="hidden" name="action" value="delete-project"><input type="hidden" name="id" value="' . h($selected['id']) . '"><input type="hidden" name="csrf" value="' . h(csrf_token()) . '"><button class="delete-button">Delete project</button></form>';
    } else echo '<div class="empty-project"><span class="empty-mark">✳</span><h2>Make a start.</h2><p>Create a project to add it to your portfolio.</p></div>';
    echo '</section></main></body></html>';
}

require_once __DIR__ . '/rest.php';
local_env();
$route = current_page('home');
if (str_starts_with(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/', '/api/v1')) portfolio_api_dispatch();
$notice = (string)($_GET['notice'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'login') {
        $username = env_value('CMS_USERNAME', 'admin'); $password = env_value('CMS_PASSWORD');
        if ($password === '' || signed_secret() === '') { render_login('CMS sign-in is not configured.'); exit; }
        if (!hash_equals($username, (string)($_POST['username'] ?? '')) || !hash_equals($password, (string)($_POST['password'] ?? ''))) { render_login('Username or password is incorrect.'); exit; }
        $expiry = (string)(time() + 43200); $token = $expiry . '.' . hash_hmac('sha256', $expiry, signed_secret());
        setcookie('kl_session', $token, ['expires'=>(int)$expiry,'path'=>'/','secure'=>!empty($_SERVER['HTTPS']) || remote_mode(),'httponly'=>true,'samesite'=>'Strict']); redirect_to('/admin');
    }
    if ($action === 'logout') { if (!is_admin() || !verify_csrf()) { http_response_code(403); exit('This sign-out form expired. Refresh the page and try again.'); } setcookie('kl_session','',['expires'=>1,'path'=>'/','secure'=>!empty($_SERVER['HTTPS']) || remote_mode(),'httponly'=>true,'samesite'=>'Strict']); redirect_to('/'); }
    if (!is_admin()) { http_response_code(401); render_login('Please sign in to manage the portfolio.'); exit; }
    if (!verify_csrf() && !in_array($action,['new'],true)) { http_response_code(403); exit('This form expired. Refresh and try again.'); }
    try {
        $content = get_content(); $content['site'] = site_defaults($content['site'] ?? []); $content['projects'] = array_values($content['projects'] ?? []);
        if ($action === 'new') {
            $id = 'project-' . bin2hex(random_bytes(5)); $content['projects'][] = ['id'=>$id,'title'=>'New project','slug'=>'new-project','summary'=>'','description'=>'','category'=>'','role'=>'','timeline'=>'','tools'=>'','outcomes'=>'','image'=>'','imageAlt'=>'','link'=>'','sourceUrls'=>[],'featured'=>false,'published'=>false]; save_content($content); redirect_to('/admin?id=' . rawurlencode($id) . '&notice=Draft+created');
        }
        if ($action === 'save-site') {
            foreach (['name','metaTitle','metaDescription','eyebrow','headline','intro','about','email','phone','portraitAlt','portrait'] as $key) $content['site'][$key] = input_string($_POST['site'] ?? [], $key, $key==='about'?5000:1000);
            $portrait = upload_image('portrait_file'); if ($portrait !== null) $content['site']['portrait'] = $portrait;
            $socials=[]; foreach (preg_split('/\R/', (string)($_POST['socials'] ?? '')) as $line) { if (!str_contains($line,'|')) continue; [$label,$url]=array_map('trim',explode('|',$line,2)); if ($label && filter_var($url,FILTER_VALIDATE_URL)) $socials[]=['label'=>$label,'url'=>$url]; } $content['site']['socials']=$socials;
            save_content($content); redirect_to('/admin?tab=site&notice=Changes+saved');
        }
        $id = (string)($_POST['id'] ?? ''); $idx = null; foreach ($content['projects'] as $i=>$p) if (($p['id'] ?? '') === $id) {$idx=$i;break;}
        if ($idx === null) throw new RuntimeException('Project not found.');
        if ($action === 'delete-project') { array_splice($content['projects'],$idx,1); save_content($content); redirect_to('/admin?notice=Project+deleted'); }
        if ($action === 'move-up' || $action === 'move-down') { $next=$idx+($action==='move-up'?-1:1); if ($next>=0 && $next<count($content['projects'])) { [$content['projects'][$idx],$content['projects'][$next]]=[$content['projects'][$next],$content['projects'][$idx]]; } save_content($content); redirect_to('/admin?id='.rawurlencode($id).'&notice=Order+updated'); }
        if ($action === 'save-project') {
            $p = $_POST['project'] ?? []; foreach (['title','slug','summary','description','category','role','timeline','tools','outcomes','link','image','imageAlt'] as $key) $content['projects'][$idx][$key] = input_string($p,$key,$key==='description'?5000:2000);
            $content['projects'][$idx]['slug'] = clean_slug($content['projects'][$idx]['slug'] ?: $content['projects'][$idx]['title']);
            $content['projects'][$idx]['sourceUrls'] = array_values(array_filter(array_map('trim',preg_split('/\R/',(string)($p['sourceUrls'] ?? ''))),fn($u)=>filter_var($u,FILTER_VALIDATE_URL)));
            $content['projects'][$idx]['featured'] = isset($_POST['featured']); $content['projects'][$idx]['published'] = isset($_POST['published']);
            $image = upload_image('project_file'); if ($image !== null) $content['projects'][$idx]['image']=$image;
            save_content($content); redirect_to('/admin?id='.rawurlencode($id).'&notice=Changes+saved');
        }
        throw new RuntimeException('Unknown CMS action.');
    } catch (Throwable $e) { http_response_code(400); $notice='Could not save: ' . $e->getMessage(); }
}

try { $content = get_content(); } catch (Throwable $e) { $content=starter_content(); $notice='Portfolio storage is unavailable. ' . $e->getMessage() . ' Check the Supabase URL, service key, and setup SQL in the Vercel production environment.'; if ($route === 'admin') http_response_code(503); }
if ($route === 'admin') {
    if (!is_admin()) { render_login($notice); exit; }
    render_admin($content, (string)($_GET['tab'] ?? 'projects'), isset($_GET['id']) ? (string)$_GET['id'] : null, $notice); exit;
}
if ($route === 'project') { render_project($content, (string)($_GET['slug'] ?? '')); exit; }
render_home($content);

