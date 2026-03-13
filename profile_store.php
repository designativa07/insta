<?php
declare(strict_types=1);

const PROFILES_JSON_FILE = __DIR__ . '/profiles.json';
const LEGACY_PROFILES_FILE = __DIR__ . '/instagram_profiles.txt';

function respond_json(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function load_profiles(): array
{
    ensure_profiles_storage();

    $json = @file_get_contents(PROFILES_JSON_FILE);
    if ($json === false || trim($json) === '') {
        return [];
    }

    $decoded = json_decode($json, true);
    if (!is_array($decoded)) {
        return [];
    }

    $profiles = [];
    foreach ($decoded as $item) {
        if (!is_array($item)) {
            continue;
        }

        $profile = normalize_profile_record($item);
        if ($profile === null) {
            continue;
        }

        $profiles[$profile['username']] = $profile;
    }

    return array_values($profiles);
}

function save_profiles(array $profiles): bool
{
    $normalizedProfiles = [];
    foreach ($profiles as $profile) {
        if (!is_array($profile)) {
            continue;
        }

        $normalized = normalize_profile_record($profile);
        if ($normalized === null) {
            continue;
        }

        $normalizedProfiles[$normalized['username']] = $normalized;
    }

    $encoded = json_encode(
        array_values($normalizedProfiles),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );

    if ($encoded === false) {
        return false;
    }

    return file_put_contents(PROFILES_JSON_FILE, $encoded . PHP_EOL, LOCK_EX) !== false;
}

function ensure_profiles_storage(): void
{
    if (!file_exists(PROFILES_JSON_FILE)) {
        migrate_legacy_profiles();
    }

    if (!file_exists(PROFILES_JSON_FILE)) {
        save_profiles([]);
    }
}

function migrate_legacy_profiles(): void
{
    if (!file_exists(LEGACY_PROFILES_FILE)) {
        return;
    }

    $lines = file(LEGACY_PROFILES_FILE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    $profiles = [];
    foreach ($lines as $line) {
        $legacyProfile = parse_legacy_profile_line($line);
        if ($legacyProfile === null) {
            continue;
        }

        $profiles[$legacyProfile['username']] = $legacyProfile;
    }

    save_profiles(array_values($profiles));
}

function parse_legacy_profile_line(string $line): ?array
{
    $parts = preg_split('/\s+/', trim($line), 2);
    if (!$parts || !isset($parts[0])) {
        return null;
    }

    $url = normalize_instagram_url($parts[0]);
    if ($url === null) {
        return null;
    }

    return build_profile(
        $url,
        parse_followers_value($parts[1] ?? '0'),
        (new DateTimeImmutable())->format(DateTimeInterface::ATOM)
    );
}

function normalize_profile_record(array $profile): ?array
{
    $url = normalize_instagram_url((string) ($profile['url'] ?? ''));
    if ($url === null) {
        return null;
    }

    $username = extract_username_from_url($url);
    if ($username === null) {
        return null;
    }

    $updatedAt = trim((string) ($profile['updated_at'] ?? ''));
    if ($updatedAt === '') {
        $updatedAt = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
    }

    $followers = parse_followers_value($profile['followers'] ?? 0);
    $history = normalize_followers_history($profile['followers_history'] ?? [], $followers, $updatedAt);

    return [
        'username' => $username,
        'url' => $url,
        'followers' => $followers,
        'updated_at' => $updatedAt,
        'followers_history' => $history,
    ];
}

function build_profile(string $url, int $followers, ?string $updatedAt = null): array
{
    $username = extract_username_from_url($url);
    if ($username === null) {
        return [];
    }

    $normalizedUpdatedAt = $updatedAt ?: (new DateTimeImmutable())->format(DateTimeInterface::ATOM);

    return [
        'username' => $username,
        'url' => $url,
        'followers' => max(0, $followers),
        'updated_at' => $normalizedUpdatedAt,
        'followers_history' => build_initial_followers_history(max(0, $followers), $normalizedUpdatedAt),
    ];
}

function normalize_instagram_url(string $url): ?string
{
    $url = trim($url);
    if ($url === '') {
        return null;
    }

    $parts = parse_url($url);
    if (!is_array($parts)) {
        return null;
    }

    $host = strtolower((string) ($parts['host'] ?? ''));
    if (!in_array($host, ['instagram.com', 'www.instagram.com'], true)) {
        return null;
    }

    $path = trim((string) ($parts['path'] ?? ''), '/');
    if ($path === '' || str_contains($path, '/')) {
        return null;
    }

    if (!preg_match('/^[a-zA-Z0-9._]+$/', $path)) {
        return null;
    }

    return 'https://www.instagram.com/' . strtolower($path) . '/';
}

function extract_username_from_url(string $url): ?string
{
    if (!preg_match('#^https://www\.instagram\.com/([a-z0-9._]+)/$#i', $url, $matches)) {
        return null;
    }

    return strtolower($matches[1]);
}

function parse_followers_value(mixed $value): int
{
    if (is_int($value)) {
        return max(0, $value);
    }

    $digits = preg_replace('/\D+/', '', (string) $value);
    if ($digits === null || $digits === '') {
        return 0;
    }

    return max(0, (int) $digits);
}

function sort_profiles(array $profiles, string $sortMode): array
{
    $sortedProfiles = array_values($profiles);

    if ($sortMode === 'followers') {
        usort($sortedProfiles, static function (array $left, array $right): int {
            return $right['followers'] <=> $left['followers'];
        });

        return $sortedProfiles;
    }

    if ($sortMode === 'alphabetical') {
        usort($sortedProfiles, static function (array $left, array $right): int {
            return strcasecmp($left['username'], $right['username']);
        });
    }

    return $sortedProfiles;
}

function sanitize_username(string $username): string
{
    $username = strtolower(trim($username));

    return preg_match('/^[a-z0-9._]+$/', $username) ? $username : '';
}

function normalize_followers_history(mixed $history, int $followers, string $updatedAt): array
{
    $normalizedHistory = [];

    if (is_array($history)) {
        foreach ($history as $point) {
            if (!is_array($point)) {
                continue;
            }

            $capturedAt = trim((string) ($point['captured_at'] ?? ''));
            if ($capturedAt === '') {
                continue;
            }

            $normalizedHistory[] = [
                'captured_at' => $capturedAt,
                'followers' => parse_followers_value($point['followers'] ?? 0),
            ];
        }
    }

    if ($normalizedHistory === []) {
        return build_initial_followers_history($followers, $updatedAt);
    }

    $lastPoint = end($normalizedHistory);
    if (!is_array($lastPoint)) {
        return build_initial_followers_history($followers, $updatedAt);
    }

    if (($lastPoint['followers'] ?? null) !== $followers || ($lastPoint['captured_at'] ?? '') !== $updatedAt) {
        $normalizedHistory[] = [
            'captured_at' => $updatedAt,
            'followers' => $followers,
        ];
    }

    return $normalizedHistory;
}

function build_initial_followers_history(int $followers, string $updatedAt): array
{
    return [[
        'captured_at' => $updatedAt,
        'followers' => max(0, $followers),
    ]];
}

function update_profile_followers(array $profile, int $followers, ?string $updatedAt = null): array
{
    $normalizedProfile = normalize_profile_record($profile);
    if ($normalizedProfile === null) {
        return [];
    }

    $timestamp = $updatedAt ?: (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
    $normalizedFollowers = max(0, $followers);
    $history = $normalizedProfile['followers_history'] ?? [];
    $lastPoint = end($history);

    if (!is_array($lastPoint) || ($lastPoint['followers'] ?? null) !== $normalizedFollowers) {
        $history[] = [
            'captured_at' => $timestamp,
            'followers' => $normalizedFollowers,
        ];
    } else {
        $history[key($history)] = [
            'captured_at' => $timestamp,
            'followers' => $normalizedFollowers,
        ];
    }

    $normalizedProfile['followers'] = $normalizedFollowers;
    $normalizedProfile['updated_at'] = $timestamp;
    $normalizedProfile['followers_history'] = array_values($history);

    return $normalizedProfile;
}

function get_latest_profiles_update(array $profiles): ?string
{
    $latestTimestamp = null;

    foreach ($profiles as $profile) {
        if (!is_array($profile) || !isset($profile['updated_at'])) {
            continue;
        }

        $timestamp = strtotime((string) $profile['updated_at']);
        if ($timestamp === false) {
            continue;
        }

        if ($latestTimestamp === null || $timestamp > $latestTimestamp) {
            $latestTimestamp = $timestamp;
        }
    }

    return $latestTimestamp === null ? null : date(DATE_ATOM, $latestTimestamp);
}
