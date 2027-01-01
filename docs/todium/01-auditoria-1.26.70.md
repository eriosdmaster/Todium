# Todium — Auditoria para Minecraft Bedrock 1.26.70

Relatório de alterações necessárias, levantado antes de qualquer modificação de código.
Data do levantamento: 2027-01-01.

## 1. Resumo

| Item | Situação |
|---|---|
| Base do Todium | PocketMine-MP oficial, branch `stable`, commit `6a7cc02e9` (lançamento 5.44.3, em desenvolvimento 5.44.4) |
| Versão suportada pela base | Bedrock **1.26.30**, protocolo **1001** |
| Versão alvo | Bedrock **1.26.70**, protocolo **2259** |
| Principal obstáculo | A partir da 1.26.40 a Mojang trocou o formato de transmissão dos pacotes centrais do protocolo |
| Testes automatizados da base | 190 testes, 72.503 asserções, todos passando (PHP 8.3.29) |

## 2. Origem e versão-base

O Todium é criado diretamente a partir do repositório oficial `pmmp/PocketMine-MP`.
O histórico completo do projeto original é preservado; o trabalho do Todium é feito em commits
próprios sobre a branch `stable`.

A equipe do PocketMine-MP anunciou o fim do suporte em 2026-07-09. O último lançamento é o 5.44.3
e a branch `stable` parou em 5.44.4-dev, já sem novas atualizações de versão do Minecraft.

## 3. Protocolo: distância entre a base e o alvo

Números de protocolo confirmados na documentação oficial da Mojang
(`Mojang/bedrock-protocol-docs`, campo `x-protocol-version`):

| Versão do jogo | Protocolo |
|---|---|
| 1.26.30 (base) | 1001 |
| 1.26.40 | 2168 |
| 1.26.50 | 2193 |
| 1.26.60 | 2225 |
| 1.26.70 (alvo) | 2259 |

### 3.1. A mudança de formato na 1.26.40 (protocolo 2168)

Na 1.26.40, os pacotes abaixo passaram a usar um novo esquema de serialização ("Cereal").
A própria Mojang descreve a troca como intencional e incompatível com os protocolos anteriores:

- `StartGamePacket`
- `LevelChunkPacket`, `SubChunkPacket`, `SubChunkRequestPacket`
- `MovePlayerPacket`, `MoveActorDeltaPacket`
- `PlayerAuthInputPacket`
- `CraftingDataPacket`, `CreativeContentPacket`
- `ItemStackRequestPacket`, `ItemStackResponsePacket`
- `AddActorPacket`, `AddItemActorPacket`, `AddPlayerPacket`, `SetActorDataPacket`
- `PlayerListPacket`, `PlayerSkinPacket`, `PlayerLocationPacket`
- `ResourcePacksInfoPacket`, `ResourcePackClientResponsePacket`
- `SetScorePacket`, `SetScoreboardIdentityPacket`
- `ClientboundMapItemDataPacket`, `StructureBlockUpdatePacket`, `PlayerUpdateEntityOverridesPacket`

Ou seja: login, inicialização do jogador, chunks, movimentação, inventário, entidades,
placares e resource packs. Todos precisam ter serialização e desserialização reescritas.

Outras alterações da 1.26.40:

- **Pacote novo:** `ClientboundUpdateSoundDataPacket` (ID 348).
- **Pacotes modificados:** `AnvilDamagePacket`, `DimensionDataPacket`, `PhotoTransferPacket`,
  `PrimitiveShapesPacket`, `RequestAbilityPacket`, `ServerboundDiagnosticsPacket`,
  `ServerToClientHandshakePacket`, `TransferPacket`.
- **Tipos:** `ConnectionRequest` (ganhou `ProfileHash`), `SerializedSkin` (ganhou `ProfileHash`),
  `PresenceConfiguration`, `GatheringsConfigurationJoinInfo`.
- **Enumerações:** `ActorFlags` (`NOT_PICKABLE_FROM_INSIDE`), `ActorType`, `LevelSoundEvent`,
  `ParticleType`.

### 3.2. Alterações na 1.26.50 (protocolo 2193)

- `ItemStackRequestPacket`: `CraftResultsDeprecated` passa a aceitar resultados vazios.
- `PlayerSkinPacket`: novos valores numéricos de textura animada e peça de persona.
- `PrimitiveShapesPacket`: `Line Gap Height` removido de `TextDataPayload`.
- `SetScorePacket`: correção do campo opcional em `RemoveScore`.
- Pacotes também afetados segundo os esquemas oficiais: `AvailableCommandsPacket`,
  `BossEventPacket`, `CommandRequestPacket`, `PlaySoundPacket`, `RequestNetworkSettingsPacket`,
  `ServerboundPackSettingChangePacket`, `StartGamePacket`, `TextPacket`.
- Pacotes novos: `SetPlayerFurnaceOptionsPacket`, `RecordStartedPacket`.

### 3.3. Alterações na 1.26.60 (protocolo 2225)

Pacotes usados pelo servidor e afetados segundo os esquemas oficiais: `AddActorPacket`,
`AddPlayerPacket`, `AnimatePacket`, `ChangeDimensionPacket`, `ClientboundUpdateSoundDataPacket`,
`LevelChunkPacket`, `LevelSoundEventPacket`, `ModalFormResponsePacket`, `PlayerListPacket`,
`RequestNetworkSettingsPacket`, `SetScorePacket`, `SetDefaultGameTypePacket`,
`ServerboundLoadingScreenPacket`, `SpawnParticleEffectPacket`, `UpdateClientOptionsPacket`.

Pacotes novos: áudio (register/play), matchmaking, cursor item drag, stonecutter,
`SetPassengerOfBlockPacket`. Enumerações ganharam anotações de valor binário.

### 3.4. Alterações na 1.26.70 (protocolo 2259)

- Pacotes usados pelo servidor e afetados: `CommandBlockUpdatePacket`,
  `ContainerRegistryCleanupPacket`, `EmoteListPacket`, `NetworkSettingsPacket`,
  `PlaySoundPacket`, `PlayerFogPacket`, `RequestNetworkSettingsPacket`,
  `ResourcePackStackPacket`, `ServerboundDiagnosticsPacket`, `StructureBlockUpdatePacket`,
  `TransferPacket`.
- Pacotes removidos: `AddVolumeEntityPacket`, `RemoveVolumeEntityPacket`.
- Pacotes novos com ID 360 a 367: chat, música, containers virtuais, entre outros.

## 4. Dependências oficiais

| Pacote | Versão usada pela base | Última versão oficial | Situação |
|---|---|---|---|
| `pocketmine/bedrock-protocol` | 58.0.1 (1.26.30) | 58.0.1 (2026-07-05) | Sem versão para 1.26.70 — precisa de atualização |
| `pocketmine/bedrock-data` | 6.7.0 (1.26.30) | 6.7.0 (2026-06-22) | Sem versão para 1.26.70 |
| `pocketmine/bedrock-item-upgrade-schema` | 1.17.0 | 1.20.0 (2026-12-11) | Já cobre a 1.26.70 |
| `pocketmine/bedrock-block-upgrade-schema` | 5.2.0 | 5.5.0 (2026-12-11) | Já cobre a 1.26.70 |
| `pocketmine/math`, `pocketmine/raklib`, `pocketmine/binaryutils`, `pocketmine/nbt` | — | — | Sem mudanças necessárias até onde a auditoria alcançou |

`bedrock-protocol` e `bedrock-data` não receberam atualização oficial depois do fim do suporte.
As alterações neles serão feitas sobre cópias integrais dos pacotes oficiais, mantendo namespaces,
estrutura e API, e instaladas pelo Composer a partir de cópias locais dentro do projeto.

## 5. Componentes do servidor a adaptar

- `src/network/mcpe/protocol` e `handler`: novos campos, novos pacotes, manipuladores.
- `src/player`: inicialização, `StartGame`, autenticação de entrada, movimentação.
- `src/world` e `src/network/mcpe/chunk`: `LevelChunkPacket` e `SubChunkPacket` novos.
- `src/block`, `src/item`, `src/entity`: registros, IDs de runtime e metadados de entidade
  (formato novo em `AddActorPacket` e `SetActorDataPacket`).
- `src/inventory`: `ItemStackRequest`/`ItemStackResponse`, `CraftingData`, `CreativeContent`.
- Resource packs: `ResourcePacksInfoPacket`, `ResourcePackStackPacket`,
  `ResourcePackClientResponsePacket`.
- Código gerado em `generated/`: mapas de blocos e itens, a regenerar com os scripts de `build/codegen`.

## 6. Limites desta auditoria

- **Sem cliente real.** Neste ambiente não há cliente Bedrock para testar conexão, login,
  movimentação, inventário e chunks. A conformidade com o protocolo só pode ser verificada
  contra os esquemas JSON oficiais da Mojang e por testes automatizados.
- **Dados da 1.26.70.** `bedrock-data` (estados de blocos, lista de itens, IDs) é extraído do
  executável do jogo. Sem uma extração oficial, o servidor funciona com os dados da 1.26.30:
  o conteúdo antigo continua correto, mas os blocos e itens novos da 1.26.40 à 1.26.70
  não ficam disponíveis.

## 7. Estado da implementação

As alterações levantadas aqui foram aplicadas na branch `todium` em commits próprios, sempre sobre o
código original do PocketMine-MP. O formato de rede de cada pacote, o método de verificação e as alterações
visíveis para plugins estão descritos em [02-formato-de-rede-1.26.70.md](02-formato-de-rede-1.26.70.md); as
melhorias próprias do Todium, em [03-melhorias-todium.md](03-melhorias-todium.md); o transporte NetherNet que os
clientes da 1.26.60 em diante usam, em [04-transporte-nethernet.md](04-transporte-nethernet.md).

| Item | Situação |
|---|---|
| `pocketmine/bedrock-protocol` 1.26.70 | Mantido em `packages/bedrock-protocol` (59.0.0+bedrock-1.26.70), instalado pelo Composer a partir do repositório local |
| Protocolo aceito pelo servidor | 2259 (`ProtocolInfo::CURRENT_PROTOCOL`), Minecraft Bedrock 1.26.70 |
| Pacotes com serializador | 219 verificados contra os esquemas da Mojang em teste automatizado |
| Pacotes montados com os dados reais (login) | 6 verificados dentro do servidor real com o plugin `tools/todium-schema-check` |
| Pacotes novos da 1.26.70 | IDs e classes criados, sem serializador |
| `bedrock-data` | Mantido em 6.7.0 (1.26.30); não há extração oficial mais recente |
| Transporte | NetherNet (WebRTC) como padrão para clientes 1.26.60+, com RakNet opcional e recuo automático quando o PHP não tem `ext-rtc`; ver [04-transporte-nethernet.md](04-transporte-nethernet.md) |
| Diagnósticos de rede do Todium | Aviso de protocolo incompatível, aviso de pacote que não decodifica e ID de pacote desconhecido |
| Ferramentas administrativas | Comando `/todium` (versões e alerta de dados defasados) |
| Teste de rede real (RakNet) | `tools/todium-netcheck/netcheck.php`: handshake RakLib e primeiros pacotes contra o servidor em execução; 11 verificações passando (9 sem os esquemas) |
| Teste de rede real (NetherNet) | `tools/todium-netcheck/netcheck-nethernet.php`: sinalização HTTP, WebRTC com os dois canais, primeiros pacotes e as duas políticas de identidade; 16 verificações passando |
| Suíte do servidor | 197 testes passando (com `MOJANG_PROTOCOL_DOCS` definido) |
| Suíte do protocolo | 764 testes passando |
| PHPStan (servidor, ferramentas e pacote do protocolo) | Sem erros |
| Inicialização do servidor | Sobe, carrega ou gera o mundo, abre a interface de rede e encerra normalmente |
