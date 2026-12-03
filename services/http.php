<?php
// Small helpers for links, output and responses.

/** Escapes text for HTML. Use it on everything that is printed. */
function e(string|int|float|null $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * The address of the project folder, e.g. "/your_folder/libsys".
 * Found by comparing the running script's file path with its address, so the folder can move without a setting.
 */
function base_path(): string
{
    static $base = null;

    if ($base === null) {
        $root = str_replace('\\', '/', (string) realpath(__DIR__ . '/..'));
        $script = str_replace('\\', '/', (string) realpath($_SERVER['SCRIPT_FILENAME']));
        $inside = substr($script, strlen($root));   // e.g. "/auth/login.php"
        $base = substr($_SERVER['SCRIPT_NAME'], 0, -strlen($inside));
    }

    return $base;
}

function url(string $path): string
{
    return base_path() . '/' . ltrim($path, '/');
}

/** The address of a style or script. It changes when the file does, so browsers never keep an old copy. */
function asset(string $path): string
{
    return url($path) . '?v=' . filemtime(__DIR__ . "/../$path");
}

function redirect(string $path): never
{
    header('Location: ' . url($path), true, 303);
    exit;
}

function is_api_request(): bool
{
    return str_starts_with($_SERVER['SCRIPT_NAME'], base_path() . '/api/');
}

/** Stops the request with a plain message: JSON for api/, a small page for the rest. */
function fail(int $status, string $message): never
{
    http_response_code($status);

    if (is_api_request()) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => $message]);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>LRN Library</title>';
        echo '<link rel="stylesheet" href="', e(url('styles/app.css')), '">';
        echo '<main class="card narrow"><h1>', $status, '</h1><p>', e($message), '</p><p><a href="', e(url('index.php')), '">Back to the library</a></p></main>';
    }

    exit;
}

function send_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

/** The first lines of every endpoint that changes something: POST, role and token. */
function api_guard(string ...$roles): array
{
    require_post();
    $user = require_role(...$roles);
    require_csrf();

    return $user;
}

/** Answers a form: errors by field ('' = general), or where to go next. */
function answer_form(array $errors, string $next): never
{
    $errors ? send_json(['errors' => $errors], 422) : send_json(['redirect' => url($next)]);
}

/**
 * Does slow work after the visitor has the whole page. Used where the time an email takes
 * would show whether an account exists. Call it before any output. In a terminal it runs at once.
 */
function after_response(callable $work): void
{
    if (PHP_SAPI === 'cli') {
        $work();
        return;
    }

    ob_start();   // keep the page together until it is finished
    ignore_user_abort(true);

    register_shutdown_function(function () use ($work): void {
        $page = '';
        while (ob_get_level() > 0) {
            $page = ob_get_clean() . $page;
        }
        if (!headers_sent()) {
            header('Content-Length: ' . strlen($page));   // the browser is done when it has this much
            header('Connection: close');
        }
        echo $page;
        flush();
        session_write_close();

        try {
            $work();
        } catch (Throwable $error) {
            error_log((string) $error);
        }
    });
}

function send_security_headers(): void
{
    // blob: only for the preview of a picture chosen for upload, which never leaves the browser
    header("Content-Security-Policy: default-src 'self'; img-src 'self' blob:; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');   // so the Back button can't show a page after logout
}
