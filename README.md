# Perfis do Instagram

Aplicação PHP simples para cadastrar, buscar, ordenar, editar e remover perfis do Instagram.

## Como rodar localmente

1. Abra um terminal na pasta do projeto.
2. Inicie o servidor embutido do PHP:

```powershell
php -S localhost:8000
```

3. Abra `http://localhost:8000` no navegador.

## Estrutura principal

- `index.php`: interface principal.
- `api.php`: endpoint para adicionar, editar, remover e ordenar perfis.
- `profile_store.php`: validação, normalização e persistência dos dados.
- `profiles.json`: arquivo gerado automaticamente com os dados estruturados.
- `instagram_profiles.txt`: fonte legada usada apenas para migração inicial, se `profiles.json` ainda não existir.

## Formato dos dados

Cada perfil é salvo em `profiles.json` com os campos:

- `username`
- `url`
- `followers`
- `updated_at`

## Teste rápido

Para validar as funções principais via terminal:

```powershell
php profile_store_test.php
```
