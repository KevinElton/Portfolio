<?php
declare(strict_types=1);
$path = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$asset = __DIR__ . '/public' . $path;
if ($path !== '/' && is_file($asset)) return false;
if ($path === '/admin' || $path === '/admin/') $_GET['route'] = 'admin';
if (str_starts_with($path, '/project/')) { $_GET['route'] = 'project'; $_GET['slug'] = basename($path); }
require __DIR__ . '/api/index.php';
