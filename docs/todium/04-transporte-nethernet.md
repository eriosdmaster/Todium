# Todium — O transporte NetherNet

Desde a 1.26.60 (outubro de 2026) os clientes Bedrock não usam mais RakNet: a Mojang removeu o RakNet do jogo e
os clientes passaram a conectar por **NetherNet**, o transporte baseado em WebRTC. Sem NetherNet, um servidor só
aceita versões anteriores à 1.26.60. O Todium implementa o NetherNet como transporte principal e mantém o RakNet
como opção para as versões antigas.

Este documento descreve como o NetherNet funciona, como o Todium o configura e como verificar a instalação.
As fontes usadas foram o guia oficial de servidores da Mojang (*Bedrock Dedicated Server Onboarding Guide*), a
especificação NetherNet do projeto dragonfly (df-mc) e o código-fonte das bibliotecas incluídas; nada foi
inventado.

## 1. Como um cliente Bedrock conecta por NetherNet

1. **Sinalização HTTP(S)** — o cliente faz `GET /v1/join` no servidor (porta TCP) e recebe o perfil da lista de
   servidores em JSON: `name`, `protocol` (2259), `version` ("1.26.70"), `level`, `players`, `maxPlayers` e
   `gameType`. Em seguida faz `POST /v1/join/<id-de-rede>` com `Content-Type: application/sdp`, onde o corpo é a
   oferta WebRTC (*Session Description Protocol*) do cliente.
2. **WebRTC** — o servidor responde ao POST com a resposta SDP e a conexão é estabelecida por ICE/DTLS/SCTP em
   UDP. Não há trickle ICE: a oferta do cliente já vem completa, com um único certificado DTLS (perfis de dados
   apenas, sem áudio/vídeo). O cliente não usa STUN/TURN próprios; o servidor pode anunciar endereços e portas.
   Clientes iOS só tentam HTTPS (BDS-23108); por isso o NetherNet do Todium pode servir a sinalização em HTTPS.
3. **Canais de dados** — dois canais SCTP:
   * *ReliableDataChannel*: ordenado, confiável, com fragmentação;
   * *UnreliableDataChannel*: não ordenado, sem retransmissão, sem fragmentação.

   Cada mensagem SCTP carrega 1 byte de cabeçalho de fragmentação (0 = fragmento único/final; N > 0 = N
   fragmentos restantes, em ordem decrescente) seguido do **payload de jogo**: exatamente o que viaja dentro de um
   quadro RakNet depois do byte `0xfe`, ou seja, o byte de compressão seguido do lote de pacotes
   (`PacketBatch`). `NetworkSession` não precisa traduzir nada; o mesmo código trata os dois transportes.
4. **Identidade (RFC 8827)** — a oferta pode trazer um atributo `a=identity`: uma asserção com um token
   GameServerToken (JWT RS256; claims `iss`, `aud`, `sub` e a chave pública do cliente `cpk`) e um JWS
   desanexado ES384 sobre as impressões digitais DTLS da oferta. O servidor responde com a própria asserção
   (JWT ES384 autoassinado com a própria chave P-384). Exigir a asserção do cliente é decisão do servidor.
   Com HTTPS o certificado é a âncora de confiança; com HTTP simples os clientes fixam a chave do servidor na
   primeira conexão (TOFU), por isso a chave tem arquivo próprio.

## 2. O que o Todium inclui

Implementar WebRTC em PHP do zero não é viável. O Todium usa as bibliotecas da Amber-PM, que são bibliotecas
de transporte (não um fork do PocketMine) — regra do projeto: não usar código de outros forks. Toda a integração
com o servidor foi escrita para o Todium:

| Dependência | O que é | Papel |
|---|---|---|
| `amber-pm/nethernet` (LGPL-3.0, via VCS, commit `06743e1`) | Biblioteca PHP de transporte NetherNet | Sinalização HTTP, negociação WebRTC, enquadramento, identidade (RFC 8827), limites e proteções |
| `ext-rtc` (MIT, binários PHP da Amber com o módulo incluso) | Extensão nativa sobre `libdatachannel` 0.24 | A camada WebRTC em si: ICE, DTLS, SCTP e os canais de dados |

A suíte de testes da biblioteca (44 testes, ~900 asserções) foi executada nesta árvore e passa. O módulo nativo
é o único componente externo do binário PHP: um servidor NetherNet precisa de um PHP com `ext-rtc` (os binários
PHP da Amber-PM 8.4 já o incluem).

## 3. Integração com o servidor

* `src/network/mcpe/nethernet/NetherNetInterface.php` — a interface de rede: implementa `AdvancedNetworkInterface`
  e escuta os eventos da biblioteca. Abre uma `NetworkSession` por conexão WebRTC com o mesmo caminho de
  pacotes do RakNet; a criptografia do jogo fica desativada porque o DTLS já criptografa o canal (e clientes
  NetherNet nunca respondem ao handshake de criptografia do jogo).
* `NetherNetSettings` — leitura e validação da seção `transport.nethernet` do `pocketmine.yml`.
* `NetherNetPacketSender` — o `PacketSender` da sessão (envia pelo canal de dados).
* `PermissiveClientIdentityHandler` — a política padrão de identidade (abaixo).
* `NetworkSession::setEncryptionHandshakeEnabled()` — o único acréscimo à sessão.
* `Server.php` — `startupPrepareNetherNetInterface()` registra o transporte; se ele falhar (por exemplo, sem
  `ext-rtc`), o servidor registra o erro e **continua com RakNet**, avisando que clientes 1.26.60+ não
  conectarão. A configuração padrão de transporte é `nethernet`; `raknet` e `[nethernet, raknet]` também são
  aceitos.

O endereço IP visto pelo servidor é o do lado TCP da sinalização (o mesmo que o RakNet veria); o bloqueio de
endereços por pacotes inválidos (`Network::blockAddress`, 5 s) vale para a sinalização HTTP, então um cliente
malicioso não consegue abrir conexões novas enquanto estiver bloqueado.

## 4. Configuração (`pocketmine.yml`)

```yaml
transport:
  name: [nethernet]          # nethernet, raknet, ou [nethernet, raknet]
  nethernet:
    signaling-port: 0         # porta TCP do servidor HTTP; 0 usa a server-port
    bind-address: 0.0.0.0
    tls:
      certificate: ""         # PEM do certificado; com chave, serve HTTPS (necessário p/ iOS)
      private-key: ""
      required: false         # true: recusa HTTP simples
    reverse-proxy:
      enabled: false          # atrás de um proxy (porta TCP compartilhada)
      header: X-Forwarded-For
      trusted-ips: []        # endereços do proxy que podem nomear o IP real
    port-range: []            # [primeira, última] porta UDP para o tráfego WebRTC; vazio = o sistema escolhe
    udp-mux: false           # um único socket UDP compartilhado por todos os clientes
    advertise-addresses: []   # "ip", "ip:porta" ou "ip:porta-publica:porta-local"
    stun-server: ""           # "host:porta" para ICE fora da rede local
    identity:
      key-file: nethernet.key  # chave P-384 da identidade do servidor (gerada na 1ª execução)
      domain: ""              # domínio na asserção; vazio deriva do nome do servidor
      verify-clients: false   # exige GameServerTokens assinados pelas chaves abaixo
      trusted-issuer: ""      # exigidos quando verify-clients é true
      trusted-audience: ""
      trusted-keys: []        # arquivos PEM públicos do emissor dos tokens
```

### Políticas de identidade do cliente

Verificar a asserção do cliente é **decisão de política do servidor** — o guia oficial da Mojang diz isso
explicitamente ("a server policy decision"): uma oferta sem `a=identity` pode ser aceita (servidor aberto) ou
recusada (autenticação obrigatória).

* **Padrão (`verify-clients: false`)** — a asserção do cliente é aceita sem verificação de assinatura: qualquer
  jogador entra, e quem identifica o jogador continua sendo o Xbox Live no login (como sempre foi no
  PocketMine-MP). O servidor avisa no log que não está verificando identidades. A asserção ainda precisa ser
  estruturalmente válida (envelope, impressões, JWS), porque o transporte a exige.
* **Estrita (`verify-clients: true`)** — o token tem que estar assinado por uma das chaves em `trusted-keys`,
  com o `iss`/`aud` configurados; quem não assina recebe `403` no POST e nunca abre a sessão.

Sobre quando o modo estrito faz sentido: o token do jogador (o **GameServerToken**, JWT RS256 emitido pelo
serviço de autenticação da Minecraft, com claims de identidade — XUID, PlayFabId, UUID, permissões — e a chave
pública do cliente `cpk`) é assinado pela Mojang, mas **as chaves públicas do serviço de autenticação não são
publicadas** — não há endpoint documentado de JWKS. Sem elas, um servidor comunitário não consegue verificar
GameServerTokens reais mesmo querendo; a implementação de referência em Go
([df-mc/go-nethernet](https://pkg.go.dev/github.com/df-mc/go-nethernet), usada pelo dragonfly) também confia no
token por padrão ("only extracts the public key from the token's `cpk` claim and trusts it unconditionally").
Portanto, para um servidor público comunitário, o padrão permissivo é o comportamento normal do ecossistema e o
login via Xbox Live segue sendo o que autentica o jogador. O modo estrito é para quem tem as chaves do emissor
(infraestrutura própria de tokens, ou chaves de parceiro da Mojang) e quer autorizar antes do WebRTC (listas de
permissão/banimento por XUID na sinalização, rejeição precoce) ou amarrar a identidade do jogador ao
certificado DTLS.

A chave do servidor (`identity.key-file`) não deve mudar depois do primeiro uso: jogadores que conectaram por
HTTP simples a fixaram.

## 5. Verificação

`tools/todium-netcheck/netcheck-nethernet.php` sobe o servidor real com o transporte NetherNet e faz o papel do
cliente com um binário PHP que tenha `ext-rtc` (por exemplo o PHP da Amber-PM):

```
php tools/todium-netcheck/netcheck-nethernet.php --php=/caminho/php-com-rtc --port=19199 --data=/tmp/pasta
```

Duas fases, 16 verificações:

* **Permissiva** (configuração padrão) — perfil da lista de servidores (protocolo 2259, versão 1.26.70);
  conexão WebRTC completa com os dois canais; troca de `RequestNetworkSettingsPacket`/`NetworkSettingsPacket`;
  um `LoginPacket` propositalmente malformado (diagnóstico do log, ver 03-melhorias); RakNet desligado; aviso de
  identidades não verificadas; parada limpa.
* **Estrita** — um cliente com token de um emissor confiável conecta e recebe as configurações de rede; um
  cliente com chaves próprias recebe `403` antes de abrir sessão; exatamente uma sessão abre; sem o aviso de
  identidades.

O teste da recusa roda **antes** do cliente confiável: o pacote malformado do cliente confiável bloqueia o
endereço do teste por 5 segundos (a mesma proteção do RakNet), e durante o bloqueio o servidor fecha novas
conexões de sinalização sem resposta.

`tools/todium-netcheck/nethernet-client.php` é o cliente de teste em si (oferta WebRTC com os dois canais,
assinatura de identidade do cliente, POST de sinalização, enquadramento e primeiros pacotes de jogo). Com
`TODIUM_NETCHECK_DUMP=<pasta>` ele salva os SDP trocados para depuração.

O `netcheck` RakNet (`netcheck.php`) continua valendo para o transporte legado; ele fixa `transport: [raknet]`
na pasta de dados dele.

## 6. Limites

* Sem `ext-rtc` no PHP, o NetherNet não sobe (o servidor cai para RakNet e avisa). Não há implementação em PHP
  puro do WebRTC.
* O cliente de teste vai até o início do login; o resto exige credenciais Xbox Live reais, como no RakNet.
* A sinalização HTTP interna não substitui um proxy de produção: para muitos clientes, rode com o
  `reverse-proxy` ou na frente de um servidor HTTP de verdade.
