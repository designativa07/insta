<?php
declare(strict_types=1);

require_once __DIR__ . '/profile_store.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    respond_json([
        'success' => true,
        'profiles' => load_profiles(),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond_json([
        'success' => false,
        'error' => 'Método não permitido.',
    ], 405);
}

$action = trim((string) ($_POST['action'] ?? ''));
$profiles = load_profiles();

switch ($action) {
    case 'add':
        $url = normalize_instagram_url((string) ($_POST['url'] ?? ''));
        if ($url === null) {
            respond_json([
                'success' => false,
                'error' => 'Informe uma URL válida de perfil do Instagram.',
            ], 422);
        }

        $username = extract_username_from_url($url);
        foreach ($profiles as $profile) {
            if ($profile['username'] === $username) {
                respond_json([
                    'success' => false,
                    'error' => 'Este perfil já está cadastrado.',
                ], 409);
            }
        }

        $profiles[] = build_profile($url, parse_followers_value($_POST['followers'] ?? 0));

        if (!save_profiles($profiles)) {
            respond_json([
                'success' => false,
                'error' => 'Não foi possível salvar o perfil.',
            ], 500);
        }

        respond_json([
            'success' => true,
            'message' => 'Perfil adicionado com sucesso.',
            'profiles' => load_profiles(),
        ], 201);

    case 'update':
        $originalUsername = sanitize_username((string) ($_POST['original_username'] ?? ''));
        if ($originalUsername === '') {
            respond_json([
                'success' => false,
                'error' => 'Perfil inválido para edição.',
            ], 422);
        }

        $url = normalize_instagram_url((string) ($_POST['url'] ?? ''));
        if ($url === null) {
            respond_json([
                'success' => false,
                'error' => 'Informe uma URL válida de perfil do Instagram.',
            ], 422);
        }

        $newUsername = extract_username_from_url($url);
        $profileIndex = null;

        foreach ($profiles as $index => $profile) {
            if ($profile['username'] === $originalUsername) {
                $profileIndex = $index;
                continue;
            }

            if ($profile['username'] === $newUsername) {
                respond_json([
                    'success' => false,
                    'error' => 'Já existe um perfil com esta URL.',
                ], 409);
            }
        }

        if ($profileIndex === null) {
            respond_json([
                'success' => false,
                'error' => 'Perfil não encontrado.',
            ], 404);
        }

        $existingProfile = $profiles[$profileIndex];
        $updatedProfile = $existingProfile;
        $updatedProfile['url'] = $url;
        $updatedProfile = update_profile_followers(
            $updatedProfile,
            parse_followers_value($_POST['followers'] ?? 0)
        );

        if ($updatedProfile === []) {
            respond_json([
                'success' => false,
                'error' => 'Não foi possível atualizar o perfil.',
            ], 500);
        }

        $profiles[$profileIndex] = $updatedProfile;

        if (!save_profiles($profiles)) {
            respond_json([
                'success' => false,
                'error' => 'Não foi possível atualizar o perfil.',
            ], 500);
        }

        respond_json([
            'success' => true,
            'message' => 'Perfil atualizado com sucesso.',
            'profiles' => load_profiles(),
        ]);

    case 'delete':
        $username = sanitize_username((string) ($_POST['username'] ?? ''));
        if ($username === '') {
            respond_json([
                'success' => false,
                'error' => 'Perfil inválido para exclusão.',
            ], 422);
        }

        $filteredProfiles = array_values(array_filter(
            $profiles,
            static fn(array $profile): bool => $profile['username'] !== $username
        ));

        if (count($filteredProfiles) === count($profiles)) {
            respond_json([
                'success' => false,
                'error' => 'Perfil não encontrado.',
            ], 404);
        }

        if (!save_profiles($filteredProfiles)) {
            respond_json([
                'success' => false,
                'error' => 'Não foi possível remover o perfil.',
            ], 500);
        }

        respond_json([
            'success' => true,
            'message' => 'Perfil removido com sucesso.',
            'profiles' => load_profiles(),
        ]);

    case 'sort':
        $sortMode = trim((string) ($_POST['sort'] ?? ''));
        if (!in_array($sortMode, ['alphabetical', 'followers'], true)) {
            respond_json([
                'success' => false,
                'error' => 'Modo de ordenação inválido.',
            ], 422);
        }

        $sortedProfiles = sort_profiles($profiles, $sortMode);
        if (!save_profiles($sortedProfiles)) {
            respond_json([
                'success' => false,
                'error' => 'Não foi possível ordenar a lista.',
            ], 500);
        }

        respond_json([
            'success' => true,
            'message' => $sortMode === 'followers'
                ? 'Lista ordenada por seguidores.'
                : 'Lista ordenada alfabeticamente.',
            'profiles' => load_profiles(),
        ]);

    default:
        respond_json([
            'success' => false,
            'error' => 'Ação inválida.',
        ], 422);
}
