<?php
declare(strict_types=1);

function portfolio_api_send(int $status, array $body, bool $private = false): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: ' . ($private ? 'no-store' : 'public, max-age=60'));
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function portfolio_api_error(int $status, string $code, string $message, bool $private = false): void {
    portfolio_api_send($status, ['success'=>false, 'error'=>['code'=>$code, 'message'=>$message]], $private);
}

function portfolio_api_admin_auth(): void {
    $header = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if ($header === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) if (strcasecmp((string)$name, 'Authorization') === 0) { $header = (string)$value; break; }
    }
    $username = '';
    $password = '';
    if (preg_match('/^Basic\s+(.+)$/i', $header, $matches)) {
        $decoded = base64_decode(trim($matches[1]), true);
        if ($decoded !== false && str_contains($decoded, ':')) [$username, $password] = explode(':', $decoded, 2);
    }
    $expectedUsername = env_value('CMS_USERNAME', 'admin');
    $expectedPassword = env_value('CMS_PASSWORD');
    if ($expectedPassword === '' || !hash_equals($expectedUsername, $username) || !hash_equals($expectedPassword, $password)) {
        header('WWW-Authenticate: Basic realm="Portfolio CMS API", charset="UTF-8"');
        portfolio_api_error(401, 'unauthorized', 'Valid CMS Basic Auth credentials are required.', true);
    }
}

function portfolio_api_body(): array {
    $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length > 65536) portfolio_api_error(413, 'payload_too_large', 'JSON request body must be 64 KB or smaller.', true);
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') portfolio_api_error(400, 'invalid_json', 'Send a JSON request body.', true);
    if (strlen($raw) > 65536) portfolio_api_error(413, 'payload_too_large', 'JSON request body must be 64 KB or smaller.', true);
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) portfolio_api_error(400, 'invalid_json', 'Request body must be a valid JSON object.', true);
    return $decoded;
}

function portfolio_api_url_or_empty(mixed $value, string $field): string {
    if (!is_string($value)) portfolio_api_error(422, 'validation_error', $field . ' must be a URL string.', true);
    $value = trim($value);
    if ($value === '') return '';
    if (str_starts_with($value, '/') && !str_starts_with($value, '//')) return $value;
    $parts = parse_url($value);
    if (!filter_var($value, FILTER_VALIDATE_URL) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http','https'], true)) {
        portfolio_api_error(422, 'validation_error', $field . ' must be an HTTP or HTTPS URL.', true);
    }
    return $value;
}

function portfolio_api_validate_project(array $input, ?array $existing = null): array {
    $project = $existing ?? ['id'=>'project-' . bin2hex(random_bytes(6)), 'title'=>'', 'slug'=>'', 'summary'=>'', 'description'=>'', 'category'=>'', 'role'=>'', 'timeline'=>'', 'tools'=>'', 'outcomes'=>'', 'image'=>'', 'imageAlt'=>'', 'link'=>'', 'sourceUrls'=>[], 'featured'=>false, 'published'=>false];
    $limits = ['title'=>160, 'slug'=>160, 'summary'=>1000, 'description'=>10000, 'category'=>180, 'role'=>500, 'timeline'=>180, 'tools'=>1000, 'outcomes'=>3000, 'image'=>2000, 'imageAlt'=>500, 'link'=>2000];
    foreach ($limits as $field => $max) {
        if (!array_key_exists($field, $input)) continue;
        if (!is_string($input[$field])) portfolio_api_error(422, 'validation_error', $field . ' must be a string.', true);
        $value = trim($input[$field]);
        if (mb_strlen($value, 'UTF-8') > $max) portfolio_api_error(422, 'validation_error', $field . ' exceeds ' . $max . ' characters.', true);
        $project[$field] = $value;
    }
    if (isset($input['title']) && trim((string)$input['title']) === '') portfolio_api_error(422, 'validation_error', 'title cannot be empty.', true);
    if (array_key_exists('slug', $input) || ($existing === null && $project['slug'] === '')) {
        $sourceSlug = (string)($input['slug'] ?? $project['title']);
        $project['slug'] = clean_slug($sourceSlug);
        if ($project['slug'] === '') portfolio_api_error(422, 'validation_error', 'Provide a title or slug containing letters or numbers.', true);
    }
    if (array_key_exists('link', $input)) $project['link'] = portfolio_api_url_or_empty($input['link'], 'link');
    if (array_key_exists('image', $input)) $project['image'] = portfolio_api_url_or_empty($input['image'], 'image');
    foreach (['featured','published'] as $flag) {
        if (array_key_exists($flag, $input)) {
            if (!is_bool($input[$flag])) portfolio_api_error(422, 'validation_error', $flag . ' must be true or false.', true);
            $project[$flag] = $input[$flag];
        }
    }
    if (array_key_exists('sourceUrls', $input)) {
        if (!is_array($input['sourceUrls']) || array_values($input['sourceUrls']) !== $input['sourceUrls']) portfolio_api_error(422, 'validation_error', 'sourceUrls must be a JSON array of HTTP or HTTPS URLs.', true);
        if (count($input['sourceUrls']) > 20) portfolio_api_error(422, 'validation_error', 'sourceUrls may contain at most 20 URLs.', true);
        $project['sourceUrls'] = [];
        foreach ($input['sourceUrls'] as $url) {
            if (!is_string($url)) portfolio_api_error(422, 'validation_error', 'Each sourceUrls entry must be an HTTP or HTTPS URL.', true);
            $validatedUrl = portfolio_api_url_or_empty($url, 'sourceUrls');
            $parts = parse_url($validatedUrl);
            if (!is_array($parts) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http','https'], true)) portfolio_api_error(422, 'validation_error', 'Each sourceUrls entry must be an HTTP or HTTPS URL.', true);
            $project['sourceUrls'][] = $validatedUrl;
        }
    }
    return $project;
}

function portfolio_api_project_by_slug(array $projects, string $slug): ?int {
    foreach ($projects as $index => $project) {
        if (clean_slug((string)($project['slug'] ?? $project['id'] ?? '')) === clean_slug($slug)) return $index;
    }
    return null;
}

function portfolio_api_public_project(array $project): array {
    $fields = ['id','title','slug','summary','description','category','role','timeline','tools','outcomes','image','imageAlt','link','featured'];
    $result = [];
    foreach ($fields as $field) if (array_key_exists($field, $project)) $result[$field] = $project[$field];
    return $result;
}

function portfolio_api_dispatch(): void {
    $path = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $path = rtrim($path, '/') ?: '/';
    if ($path === '/api/v1' || $path === '/api/v1/health') {
        if ($method !== 'GET') { header('Allow: GET'); portfolio_api_error(405, 'method_not_allowed', 'Use GET for this endpoint.'); }
        try { get_content(); }
        catch (Throwable $e) { portfolio_api_error(503, 'storage_unavailable', 'Portfolio storage is unavailable. Check the CMS database configuration.'); }
        portfolio_api_send(200, ['success'=>true, 'data'=>['api'=>'Kevin Librero Portfolio API','version'=>'1.0','storage'=>'available']]);
    }

    if ($path === '/api/v1/site') {
        if ($method !== 'GET') { header('Allow: GET'); portfolio_api_error(405, 'method_not_allowed', 'Use GET for this endpoint.'); }
        try { $content = get_content(); }
        catch (Throwable $e) { portfolio_api_error(503, 'storage_unavailable', 'Portfolio storage is unavailable. Check the CMS database configuration.'); }
        $site = site_defaults($content['site'] ?? []);
        $fields = ['name','metaTitle','metaDescription','eyebrow','headline','intro','about','email','phone','portrait','portraitAlt','socials'];
        $publicSite = []; foreach ($fields as $field) $publicSite[$field] = $site[$field];
        portfolio_api_send(200, ['success'=>true, 'data'=>$publicSite]);
    }

    if (preg_match('#^/api/v1/projects(?:/([^/]+))?$#', $path, $matches)) {
        if ($method !== 'GET') { header('Allow: GET'); portfolio_api_error(405, 'method_not_allowed', 'Public project endpoints are read-only.'); }
        try { $content = get_content(); }
        catch (Throwable $e) { portfolio_api_error(503, 'storage_unavailable', 'Portfolio storage is unavailable. Check the CMS database configuration.'); }
        $projects = array_values(array_filter($content['projects'] ?? [], fn($p) => !empty($p['published'])));
        usort($projects, fn($a,$b) => ((int)!empty($b['featured'])) <=> ((int)!empty($a['featured'])));
        if (isset($matches[1]) && $matches[1] !== '') {
            foreach ($projects as $project) if (clean_slug((string)($project['slug'] ?? $project['id'] ?? '')) === clean_slug(rawurldecode($matches[1]))) portfolio_api_send(200, ['success'=>true, 'data'=>portfolio_api_public_project($project)]);
            portfolio_api_error(404, 'not_found', 'Published project was not found.');
        }
        $data = array_map('portfolio_api_public_project', $projects);
        portfolio_api_send(200, ['success'=>true, 'data'=>$data, 'meta'=>['total'=>count($data)]]);
    }

    if (preg_match('#^/api/v1/admin/projects(?:/([^/]+))?$#', $path, $matches)) {
        portfolio_api_admin_auth();
        $slug = isset($matches[1]) ? rawurldecode($matches[1]) : null;
        try {
            $content = get_content();
            $content['projects'] = array_values($content['projects'] ?? []);
            if ($method === 'GET' && $slug === null) {
                portfolio_api_send(200, ['success'=>true, 'data'=>$content['projects'], 'meta'=>['total'=>count($content['projects'])]], true);
            }
            if ($method === 'POST' && $slug === null) {
                $input = portfolio_api_body();
                if (trim((string)($input['title'] ?? '')) === '') portfolio_api_error(422, 'validation_error', 'title is required.', true);
                $project = portfolio_api_validate_project($input);
                if (portfolio_api_project_by_slug($content['projects'], $project['slug']) !== null) portfolio_api_error(409, 'slug_conflict', 'A project with this slug already exists.', true);
                $content['projects'][] = $project;
                save_content($content);
                portfolio_api_send(201, ['success'=>true, 'data'=>$project], true);
            }
            if ($slug !== null) {
                $index = portfolio_api_project_by_slug($content['projects'], $slug);
                if ($method === 'GET') {
                    if ($index === null) portfolio_api_error(404, 'not_found', 'Project was not found.', true);
                    portfolio_api_send(200, ['success'=>true, 'data'=>$content['projects'][$index]], true);
                }
                if ($method === 'PATCH') {
                    if ($index === null) portfolio_api_error(404, 'not_found', 'Project was not found.', true);
                    $input = portfolio_api_body();
                    $project = portfolio_api_validate_project($input, $content['projects'][$index]);
                    $duplicate = portfolio_api_project_by_slug($content['projects'], $project['slug']);
                    if ($duplicate !== null && $duplicate !== $index) portfolio_api_error(409, 'slug_conflict', 'A project with this slug already exists.', true);
                    $content['projects'][$index] = $project;
                    save_content($content);
                    portfolio_api_send(200, ['success'=>true, 'data'=>$project], true);
                }
                if ($method === 'DELETE') {
                    if ($index === null) portfolio_api_error(404, 'not_found', 'Project was not found.', true);
                    array_splice($content['projects'], $index, 1);
                    save_content($content);
                    portfolio_api_send(200, ['success'=>true, 'data'=>['deletedSlug'=>clean_slug($slug)]], true);
                }
            }
        } catch (Throwable $e) {
            portfolio_api_error(503, 'storage_unavailable', 'Could not access or save portfolio data. Check the CMS database configuration.', true);
        }
        header('Allow: GET, POST, PATCH, DELETE');
        portfolio_api_error(405, 'method_not_allowed', 'Method is not supported for this endpoint.', true);
    }

    portfolio_api_error(404, 'not_found', 'API endpoint was not found.');
}
