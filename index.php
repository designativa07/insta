<?php
declare(strict_types=1);

require_once __DIR__ . '/profile_store.php';

$profiles = load_profiles();
$latestUpdate = get_latest_profiles_update($profiles);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Perfis do Instagram</title>
    <link rel="stylesheet" href="app.css">
    <script async src="https://www.instagram.com/embed.js"></script>
</head>
<body>
    <div class="page-shell" id="contentWrapper">
        <header class="page-header">
            <h1>Perfis do Instagram</h1>
            <p>Gerencie a lista com busca, ordenação, edição individual e histórico manual de seguidores.</p>
            <p class="page-meta" id="pageMeta">
                <?php if ($latestUpdate !== null): ?>
                    Base de seguidores atualizada em <?php echo htmlspecialchars($latestUpdate, ENT_QUOTES, 'UTF-8'); ?>.
                <?php else: ?>
                    Base de seguidores ainda sem atualização registrada.
                <?php endif; ?>
            </p>
        </header>

        <section class="control-panel">
            <form id="addProfileForm" class="add-form">
                <div class="field-group">
                    <label for="profileUrl">URL do perfil</label>
                    <input
                        type="url"
                        id="profileUrl"
                        name="url"
                        placeholder="https://www.instagram.com/nome_do_perfil/"
                        required
                    >
                </div>

                <div class="field-group small">
                    <label for="profileFollowers">Seguidores salvos</label>
                    <input
                        type="number"
                        id="profileFollowers"
                        name="followers"
                        min="0"
                        step="1"
                        placeholder="0"
                    >
                </div>

                <button type="submit">Adicionar perfil</button>
            </form>

            <div class="toolbar">
                <div class="field-group">
                    <label for="searchInput">Buscar perfil</label>
                    <input
                        type="search"
                        id="searchInput"
                        placeholder="Busque por nome de usuário ou URL"
                    >
                </div>

                <div class="toolbar-actions">
                    <button type="button" class="secondary-button" data-sort="alphabetical">Ordem alfabética</button>
                    <button type="button" class="secondary-button" data-sort="followers">Mais seguidores</button>
                </div>
            </div>

            <div id="statusMessage" class="status-message" aria-live="polite"></div>
        </section>

        <p id="resultsSummary" class="results-summary"></p>

        <section id="profileContainer" class="profile-container" aria-live="polite"></section>

        <section id="emptyState" class="empty-state hidden">
            Nenhum perfil encontrado para os filtros atuais.
        </section>
    </div>

    <div id="editModal" class="modal hidden" aria-hidden="true">
        <div class="modal-content">
            <h2>Editar perfil</h2>

            <form id="editProfileForm" class="modal-form">
                <input type="hidden" id="editOriginalUsername" name="original_username">

                <div class="field-group">
                    <label for="editProfileUrl">URL do perfil</label>
                    <input type="url" id="editProfileUrl" name="url" required>
                </div>

                <div class="field-group">
                    <label for="editProfileFollowers">Seguidores salvos</label>
                    <input type="number" id="editProfileFollowers" name="followers" min="0" step="1">
                </div>

                <div class="modal-buttons">
                    <button type="button" class="secondary-button" id="closeModalButton">Cancelar</button>
                    <button type="submit">Salvar alterações</button>
                </div>
            </form>
        </div>
    </div>

    <div class="zoom-controls">
        <button type="button" class="zoom-btn" id="zoomInButton" aria-label="Aumentar zoom">+</button>
        <button type="button" class="zoom-btn" id="zoomOutButton" aria-label="Diminuir zoom">-</button>
    </div>

    <script>
        window.initialProfiles = <?php echo json_encode(
            $profiles,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        ); ?>;
    </script>
    <script src="app.js"></script>
</body>
</html>
