# Fluxo GitFlow

Este projeto usa GitFlow conforme a [ADR-0018](../adr/0018-gitflow-branches-e-releases.md).
A branch `main` representa o código pronto para produção. A branch `develop`
integra o trabalho destinado à próxima versão.

## Configuração inicial do repositório

Crie `develop` a partir da `main` atual e publique-a:

```sh
git switch main
git pull --ff-only origin main
git switch -c develop
git push -u origin develop
```

Configure proteção para `main` e `develop` no GitHub:

- exigir Pull Request e os checks de CI;
- impedir push direto e force push;
- exigir resolução de conversas de revisão;
- permitir bypass apenas a administradores autorizados, com justificativa;
- manter merge commits habilitados e desabilitar squash merge para essas
  branches.

Proteja também tags `v*` contra atualização e remoção. GitHub Actions valida os
commits, mas a promoção e o deploy continuam sob autoridade do Jenkins,
conforme o [runbook de produção](production-runbook.md).

## Desenvolver uma funcionalidade

Crie a branch a partir de `develop`, implemente e abra PR para `develop`:

```sh
git switch develop
git pull --ff-only origin develop
git switch -c feature/minha-funcionalidade
# implemente e faça commits
git push -u origin feature/minha-funcionalidade
```

Após aprovação e CI verde, integre por merge commit e remova a branch de
funcionalidade.

## Preparar uma release

Crie `release/<versao>` a partir de `develop`. Use essa branch para ajustes de
estabilização, documentação da versão e correções aprovadas. Não inclua novas
funcionalidades durante a estabilização.

Abra PRs da release para `main` e `develop`. Depois que os checks e a aprovação
operacional passarem:

1. Integre a release em `main` por merge commit.
2. Crie uma tag anotada `v<versao>` no commit integrado e publique-a.
3. Integre a release em `develop` por merge commit para preservar ajustes de
   estabilização.
4. Remova a branch `release/<versao>` após as duas integrações.

Exemplo de tag:

```sh
git switch main
git pull --ff-only origin main
git tag -a v1.2.0 -m "Release 1.2.0"
git push origin v1.2.0
```

A publicação da tag é feita após o merge aprovado em `main`. A tag identifica o
código candidato à promoção; não substitui os gates e a aprovação de produção.

## Corrigir produção

Crie `hotfix/<versao-ou-descricao>` a partir de `main`, aplique a correção e
abra PRs para `main` e `develop`. Após CI e aprovação:

1. Integre em `main` por merge commit.
2. Crie e publique a tag `v<versao>` correspondente.
3. Integre o hotfix em `develop` por merge commit ou resolva o conflito
   preservando a correção.
4. Remova a branch temporária.

## CI e destinos de Pull Request

O workflow `CI` executa em pushes para `main`, `develop`, `feature/**`,
`release/**` e `hotfix/**`. Pull Requests destinados a `develop`, `main` ou
`release/**` executam os mesmos checks. O fluxo normal usa PR de `feature/**`
para `develop`, de `release/**` para `main` e `develop`, e de `hotfix/**` para
`main` e `develop`.

Pull Requests para `main` são usados para releases e hotfixes. Jenkins permanece
a autoridade de build/release/deploy e aplica as aprovações de produção
estabelecidas no runbook.
