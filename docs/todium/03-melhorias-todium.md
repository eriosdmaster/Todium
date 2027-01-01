# Todium — Melhorias em relação ao PocketMine-MP

As melhorias do Todium são acréscimos pequenos e isolados sobre o código original do PocketMine-MP. Nenhuma delas
substitui um sistema que já funcionava, nenhuma muda namespace, API de plugins ou formato de dados, e cada uma pode
ser removida apagando o bloco marcado com `Todium:` no código.

## 1. Diagnóstico de protocolo incompatível

`SessionStartPacketHandler::handleRequestNetworkSettings()` continua recusando clientes de outra versão exatamente
como antes (PlayStatus `LOGIN_FAILED_CLIENT`/`LOGIN_FAILED_SERVER` e desconexão). O PocketMine-MP só registava
`Session closed: Incompatible protocol version (1001)`, que mostra o número do cliente e nada sobre o servidor.

O Todium acrescenta uma linha de aviso antes da desconexão:

```
[Server thread/WARNING]: [NetworkSession: 127.0.0.2 32812] Rejected connection with client protocol 1001; this server accepts protocol 2259 (Minecraft Bedrock 1.26.70). The client is older than the server
```

A mensagem nomeia os dois lados e diz qual está desatualizado (números de protocolo crescem a cada versão do
Minecraft). A mensagem é montada por `SessionStartPacketHandler::describeMismatch()`, um método público e estático
que plugins ou ferramentas podem reaproveitar.

## 2. Diagnóstico de pacotes que o servidor não consegue ler

No PocketMine-MP, um pacote que falha ao decodificar desconecta o cliente com `Bad packet` e bloqueia o endereço por
cinco segundos; a única pista sobre a causa é um despejo em nível de depuração, que não aparece na configuração
padrão de log. Num fork que acompanha uma versão nova do jogo, esse é justamente o momento em que o administrador
precisa saber qual pacote não bate com o cliente.

Em `NetworkSession::handleDataPacket()`, o Todium registra um aviso antes de desconectar:

```
[Server thread/WARNING]: [NetworkSession: 127.0.0.3 57957] Failed to decode LoginPacket (ID 1) (1 bytes): LoginPacket: Need at least 4 bytes, but only have 0 bytes | payload: 01
```

A linha traz o nome e o ID do pacote, o tamanho recebido, a mensagem do erro e uma amostra hexadecimal do
conteúdo (até 64 bytes). Um pacote com ID desconhecido passou a ser relatado com o ID:

```
[Server thread/INFO]: [NetworkSession: 127.0.0.4 60718] Session closed: Bad packet: Unknown packet received (ID 400)
```

O comportamento (desconexão, bloqueio, mensagens anteriores em nível de depuração) não mudou. Como cada falha
encerra a sessão, no máximo um aviso desse tipo é emitido por conexão.

## 3. Comando `/todium`

Mostra, em uma tela, o que levaria três consultas a arquivos diferentes:

```
---- Todium 5.44.4+dev ----
Fork of PocketMine-MP 5.44.4 (commit <hash do git>)
Minecraft Bedrock: 1.26.70 (protocol 2259)
Transports: nethernet (NetherNet serves Minecraft 1.26.60 and newer)
pocketmine/bedrock-protocol: 59.0.0+bedrock-1.26.70, maintained with Todium
pocketmine/bedrock-data: 6.7.0+bedrock-1.26.30 (generated for Minecraft 1.26.30, protocol 1001)
WARNING: the data files are for protocol 1001 but the server accepts protocol 2259. Blocks, items, recipes and biomes added in Minecraft 1.26.70 are not available until a matching pocketmine/bedrock-data release is installed.
```

* A linha `Transports` lista os transportes que o servidor aceitou de fato ao iniciar (com `nethernet` no
  comando, os clientes da 1.26.60 em diante conectam; só com `raknet`, não conectam).
* A última linha só aparece quando o protocolo dos arquivos de dados (`protocol_info.json` do `bedrock-data`) é
  diferente do protocolo aceito pelo servidor — hoje é o caso, porque o `bedrock-data` oficial disponível é o da
  1.26.30.
* O comando usa a permissão de `/version` (`pocketmine.command.version`), portanto aparece para console,
  operadores e jogadores, sem criar permissão nova.
* As mensagens do Todium estão em inglês direto no código: as chaves de tradução do PocketMine-MP são geradas a
  partir de `resources/translations/eng.ini` e não foram alteradas.

Implementação: `src/command/defaults/TodiumCommand.php`, registrado em `SimpleCommandMap` como os demais comandos
padrão. O relatório é montado por `TodiumCommand::buildReport()`, que lê os metadados reais do Composer e o
`protocol_info.json` real.

## 4. Ferramentas de verificação

| Ferramenta | O que faz | Como executar |
|---|---|---|
| `SchemaRoundTripTest` (pacote do protocolo) | Codifica cada pacote com o Todium, decodifica com os esquemas JSON da Mojang, recodifica e compara os bytes | `MOJANG_PROTOCOL_DOCS=<pasta json> php vendor/bin/phpunit ...` (ver [02-formato-de-rede-1.26.70.md](02-formato-de-rede-1.26.70.md)) |
| Plugin `tools/todium-schema-check` | Codifica, dentro do servidor real, os pacotes montados a partir dos dados (biomas, atores, receitas, itens, comandos, configurações de rede) e os valida com os esquemas | Ver o `README.md` da pasta |
| `tools/todium-netcheck/netcheck.php` | Sobe o servidor real e conversa com ele pela rede como um cliente Bedrock iniciaria uma conexão | Abaixo |
| `tools/todium-build` | Workflow de compilação: produz o `Todium.phar` e o binário PHP 8.4.27 com a extensão NetherNet, com fontes pinadas e verificação de cada passo | [README do workflow](../../tools/todium-build/README.md) |

### 4.1. Teste de rede (`netcheck`)

```
php tools/todium-netcheck/netcheck.php [--php=/caminho/do/php] [--port=19199] [--data=/tmp/todium-netcheck-data] [--docs=/pasta/json]
```

Use o binário do PHP do PocketMine (com as extensões `pmmpthread`, `encoding` e `sockets`). O script sobe o
servidor a partir desta árvore de código em uma pasta de dados própria, executa os cenários abaixo pela interface
RakLib real e, ao final, envia `stop` e confere a saída do servidor. O código de saída é 0 quando todas as
verificações passam.

| Cenário | O que é verificado |
|---|---|
| Cliente com protocolo 1001 (1.26.30) | recebe `PlayStatusPacket` com `LOGIN_FAILED_CLIENT`; a resposta confere com o esquema da Mojang; o log contém o aviso da seção 1 |
| Cliente com protocolo 2259 | recebe `NetworkSettingsPacket` (compressão de tudo, zlib); a resposta confere com o esquema da Mojang |
| `LoginPacket` só com o cabeçalho | o log contém o aviso da seção 2 e a sessão é encerrada com `Bad packet: Error processing LoginPacket` |
| Pacote com ID 400 (inexistente) | a sessão é encerrada com `Bad packet: Unknown packet received (ID 400)` |
| Comando `todium` pelo console | o relatório da seção 3 aparece na saída |

O handshake usado é o do RakNet: `OpenConnectionRequest1`/`Reply1`, `OpenConnectionRequest2`/`Reply2`,
`ConnectionRequest`, `ConnectionRequestAccepted` e `NewIncomingConnection`, montados com as próprias classes da
biblioteca `raklib` do Composer. O teste para onde um cliente real enviaria o `LoginPacket`: tudo depois disso
exige as credenciais Xbox Live de uma conta real.

A pasta de dados é reaproveitada entre execuções, então a segunda execução em diante também carrega um mundo já
salvo pelo servidor em vez de gerá-lo.

Resultado da última execução (com os esquemas da Mojang): 11 verificações, 0 falhas. Sem `--docs`, as duas
verificações de esquema são omitidas e o resultado é 9 verificações, 0 falhas.

### 4.2. Teste de rede NetherNet (`netcheck-nethernet`)

```
php tools/todium-netcheck/netcheck-nethernet.php --php=/caminho/do/php-com-ext-rtc [--port=19199] [--data=/tmp/pasta]
```

O `--php` precisa apontar um binário PHP com a extensão `ext-rtc` (os binários PHP da Amber-PM a incluem).
O teste sobe o servidor com o transporte NetherNet e faz o papel do cliente: a fase permissiva confere o perfil
da lista de servidores, a conexão WebRTC com os dois canais de dados, a troca de `RequestNetworkSettings`/
`NetworkSettings` e o diagnóstico do pacote malformado; a fase estrita confere que um cliente com token
confiável conecta e que um cliente com chaves próprias recebe `403` antes de abrir sessão. São 16 verificações.
Detalhes do transporte e das políticas de identidade em
[04-transporte-nethernet.md](04-transporte-nethernet.md).

## 5. Transporte NetherNet

A partir da 1.26.60 os clientes Bedrock não têm mais RakNet: o Todium ganhou o transporte NetherNet (WebRTC com
sinalização HTTP) como padrão, mantendo o RakNet para versões antigas e como recuo automático quando o PHP não
tem a extensão `ext-rtc`. A configuração vive em `transport:` no `pocketmine.yml`, o comando `/todium` passa a
mostrar os transportes em execução e a sessão de jogo não muda (o payload NetherNet é o mesmo que viajava dentro
dos quadros RakNet). Documento completo:
[04-transporte-nethernet.md](04-transporte-nethernet.md).

## 6. Compatibilidade

* Nenhum evento, permissão, comando ou método público do PocketMine-MP foi removido ou teve a assinatura alterada
  por estas melhorias.
* O único texto visível ao jogador que mudou é a razão `Bad packet` no log, que ganhou o ID do pacote; a tela de
  desconexão do cliente continua sendo a mesma.
* Plugins que tratam `DataPacketReceiveEvent`, `DataPacketDecodeEvent` ou `SessionStartPacketHandler` continuam
  funcionando: os avisos são apenas registros de log.
* O transporte NetherNet é uma interface de rede nova ao lado do RakLib; plugins que usam `NetworkSession`,
  eventos de pacote e o agendador não notam a diferença. Plugins que assumem RakNet em nível de transporte
  (endereçamento UDP bruto, por exemplo) continuam funcionando pelo RakNet quando ele está ativo.
* `NetworkSession` ganhou o método público `setEncryptionHandshakeEnabled()`; nenhum comportamento existente
  mudou (o handshake de criptografia segue ligado por padrão em todas as sessões RakNet).
