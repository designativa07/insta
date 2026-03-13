<?php
declare(strict_types=1);

require_once __DIR__ . '/profile_store.php';

$tests = [
    'normaliza_url_instagram' => static function (): bool {
        return normalize_instagram_url('https://instagram.com/Meu.Perfil') === 'https://www.instagram.com/meu.perfil/';
    },
    'rejeita_url_invalida' => static function (): bool {
        return normalize_instagram_url('https://www.google.com/teste') === null;
    },
    'parse_seguidores_legados' => static function (): bool {
        return parse_followers_value('1.400.000/') === 1400000;
    },
    'cria_perfil_estruturado' => static function (): bool {
        $profile = build_profile('https://www.instagram.com/exemplo/', 10, '2026-01-01T10:00:00+00:00');
        return $profile['username'] === 'exemplo'
            && $profile['followers'] === 10
            && $profile['updated_at'] === '2026-01-01T10:00:00+00:00'
            && count($profile['followers_history']) === 1;
    },
    'adiciona_historico_quando_seguidores_mudam' => static function (): bool {
        $profile = build_profile('https://www.instagram.com/exemplo/', 10, '2026-01-01T10:00:00+00:00');
        $updated = update_profile_followers($profile, 15, '2026-01-02T10:00:00+00:00');
        return count($updated['followers_history']) === 2
            && $updated['followers_history'][1]['followers'] === 15;
    },
    'busca_ultima_atualizacao' => static function (): bool {
        $latest = get_latest_profiles_update([
            ['updated_at' => '2026-01-01T10:00:00+00:00'],
            ['updated_at' => '2026-01-05T10:00:00+00:00'],
        ]);
        return $latest === '2026-01-05T10:00:00+00:00';
    },
];

$failedTests = [];

foreach ($tests as $name => $test) {
    if (!$test()) {
        $failedTests[] = $name;
    }
}

if ($failedTests !== []) {
    fwrite(STDERR, "Falha nos testes: " . implode(', ', $failedTests) . PHP_EOL);
    exit(1);
}

echo "Todos os testes passaram." . PHP_EOL;
