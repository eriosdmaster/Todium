# Workflow de build do Todium

Compila o **binário PHP** (com a extensão NetherNet) e o **Todium.phar** a partir da árvore de código.

```
build-all.sh [pasta-de-build] [threads]
```

Resultados na pasta de build:

| Arquivo | Conteúdo |
|---|---|
| `Todium.phar` | o servidor empacotado |
| `todium-php-linux-x86_64.tar.gz` | o binário PHP do Todium: PHP 8.4.27 ZTS com as extensões do PocketMine-MP e o `rtc` (NetherNet), pronto para rodar o phar |

## Passos

| Script | O que faz |
|---|---|
| `build-tools.sh` | Compila as ferramentas que o ambiente pode não ter (bison, libtool, ninja, patchelf; o re2c vem do pacote pinado da Amber) em `.tools/` — nada é instalado no sistema |
| `build-php.sh` | Compila o PHP 8.4.27 ZTS x86_64 com o conjunto de extensões do PocketMine-MP, usando os scripts oficiais do pmmp (`php-build-scripts`) |
| `build-rtc.sh` | Compila o `ext-rtc` e o `libdatachannel` com o script da Amber (commit fixado) contra o PHP recém-compilado, e os coloca dentro do bundle |
| `build-phar.sh` | Monta o `Todium.phar` em uma cópia limpa da árvore (instalação sem dependências de desenvolvimento) e o testa no layout de release (phar + `start.sh` + bundle PHP lado a lado): o servidor tem que subir pelo launcher e abrir o transporte NetherNet |

Cada passo verifica o próprio resultado (a versão do PHP, as extensões presentes, o carregamento do rtc,
o boot do phar). Um passo só roda se o anterior produziu o que ele espera.

## Decisões de pinamento

Tudo é fixado por commit ou hash; nada é resolvido para "última versão":

* **php-build-scripts** no commit `3296ff36`, com dois desvios documentados no código:
  * PHP **8.4.27** (a versão que o ext-rtc mira, com as correções de segurança de 2026-10-21) no lugar da 8.4.16;
  * OpenSSL **3.5.5** (a versão fixada no lock do ext-rtc) no lugar da 3.6.0 — assim o PHP e a pilha WebRTC
    compartilham um único `libssl`/`libcrypto` no processo.
* **ext-rtc** no commit `e2257cb`, com o `libdatachannel` 0.24.6 e os patches do lock do próprio repositório,
  construídos pelo script da Amber sem modificações.
* As fontes das ferramentas (bison, libtool, ninja, patchelf) são verificadas por SHA-256.

## Pré-requisitos

Um Linux x86_64 com `gcc`, `g++`, `make`, `cmake`, `autoconf`, `automake`, `pkg-config`, `git`, `curl`,
`perl` (o OpenSSL precisa) e acesso à rede. As bibliotecas de desenvolvimento do sistema não são
necessárias: o PHP compila as suas (zlib, gmp, OpenSSL, curl, libyaml, LevelDB, libxml2, libzip, sqlite3,
libdeflate).

Em um ambiente com as ferramentas de build já disponíveis (por exemplo um CI com `apt install bison
libtool ninja-build patchelf re2c`), o `build-tools.sh` não constrói nada — ele só confere o que falta.

A compilação leva da ordem de uma hora em duas CPUs e ocupa uns 4 GB de disco durante o processo.

## Layout do bundle de PHP

O mesmo do PocketMine: `bin/php7/{bin,lib}` com o `php.ini` ao lado do binário. A pasta `lib/` carrega o
`libdatachannel`, o OpenSSL 3.5.5 e o `libstdc++` que o rtc precisa, resolvidos por RPATH relativo — o
bundle funciona em qualquer diretório. O `rtc.so` fica no diretório de extensões do bundle.

O `php.ini` fica exatamente como o pmmp o gera, sem menção ao rtc: o `extension_dir` compilado no binário
é o da máquina onde ele foi gerado (o mesmo vale para os binários oficiais do pmmp — o opcache deles só
carrega onde foram compilados), e um `extension_dir` no ini seria absoluto (quebra quando o bundle muda
de lugar) ou relativo (o PHP resolve contra o CWD do processo). Quem aponta o binário para o diretório
de extensões ao seu lado é o `start.sh` do Todium (`-d extension_dir=...`, e `-d extension=rtc.so`
quando o módulo existe). Para subir o servidor, descompacte o phar e o bundle lado a lado e use o
`start.sh` do Todium; o smoke test do workflow valida exatamente esse layout.

## CI

`.github/workflows/todium-build.yml` executa este workflow no GitHub Actions (Ubuntu 24.04, ferramentas
via apt) e publica os dois artefatos. Localmente, os mesmos scripts produzem os mesmos arquivos.
