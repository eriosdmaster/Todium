# Todium — Formato de rede para Minecraft Bedrock 1.26.70

Este documento descreve como o formato dos pacotes foi atualizado do protocolo 1001 (1.26.30) para o
protocolo 2259 (1.26.70), como cada alteração foi verificada e o que ainda não foi verificado.

## 1. Resumo

* O `pocketmine/bedrock-protocol` oficial é mantido dentro do fork, em `packages/bedrock-protocol`,
  na versão `59.0.0+bedrock-1.26.70`. A estrutura, os namespaces e a API pública da biblioteca foram
  preservados; as alterações são edições pontuais nos serializadores dos pacotes que mudaram.
* `ProtocolInfo::CURRENT_PROTOCOL` é 2259 e `ProtocolInfo::MINECRAFT_VERSION_NETWORK` é `1.26.70`.
* Todos os pacotes com serializador (219) passam por um teste de conformidade contra os esquemas
  JSON publicados pela Mojang para a 1.26.70 (`SchemaRoundTripTest`). Os pacotes que o servidor
  monta a partir dos dados reais durante o login também foram conferidos com os esquemas
  (seção 4).
* Nenhum cliente 1.26.70 real foi usado: a conformidade com os esquemas é a única verificação
  possível neste ambiente (seção 6).

## 2. Método de verificação

A Mojang publica, em [Mojang/bedrock-protocol-docs](https://github.com/Mojang/bedrock-protocol-docs),
um esquema JSON por tipo de pacote com a ordem dos campos (`x-ordinal-index`), os tipos, as opções de
serialização e a lista de campos obrigatórios. Todium inclui um codec que lê e grava bytes segundo
esses esquemas (`packages/bedrock-protocol/tools/mojang_schema/SchemaCodec.php`).

Regras de serialização seguidas pelo codec e pelos serializadores do fork:

* Inteiros com a opção `Compression` são VarInt (ZigZag para tipos com sinal, direto para tipos sem
  sinal); sem a opção, têm largura fixa little-endian. `Big Endian` e `No size compression` (contagem
  em uint32 fixo) são tratados conforme indicado.
* Enum com `Enum-as-Value` são gravados pelo valor binário do membro.
* Vetores têm contagem em VarInt seguida dos elementos; as opções declaradas no vetor valem para os
  elementos. Vetores de tamanho fixo (`minItems` = `maxItems`) também levam contagem.
* Mapas (`additionalProperties`) têm contagem em VarInt seguida de pares chave/valor, sem bytes de
  presença.
* Campo opcional (fora de `required`) é precedido de um byte de presença. A ausência da lista
  `required` em esquemas de objetos pequenos é ambígua; nos mapas os pares chave/valor foram
  tratados como obrigatórios.
* Propriedades `oneOf` são variantes marcadas: um VarInt sem sinal seleciona a alternativa pelo
  índice e o payload da alternativa vem em seguida. Em geral a alternativa repete o tipo como um
  campo próprio.
* Propriedades sem `type` são NBT de rede bruto, sem prefixo de tamanho.

O teste de conformidade (`SchemaRoundTripTest`, executado pela suíte do pacote quando a variável de
ambiente `MOJANG_PROTOCOL_DOCS` aponta para a pasta `json/` da versão) faz o seguinte para cada
pacote: preenche o pacote com valores representativos (`PacketAutoFiller`/`PacketSamples`), codifica
com o BedrockProtocol, decodifica com o esquema, codifica novamente a partir da árvore decodificada e
compara os bytes; por fim o BedrockProtocol decodifica e recodifica os mesmos bytes. Qualquer
divergência de ordem, largura ou byte de presença faz o teste falhar. O mesmo roteiro está disponível
pela linha de comando: `php packages/bedrock-protocol/tools/mojang_schema/round-trip-all.php <pasta json>`.

A suíte completa do pacote é executada a partir da raiz do fork, com o PHPUnit do servidor:

```
MOJANG_PROTOCOL_DOCS=/caminho/da/pasta/json php vendor/bin/phpunit -c packages/bedrock-protocol/phpunit.xml.dist
```

Sem a variável de ambiente, os testes que dependem dos esquemas são ignorados.

Além disso, grupos de pacotes críticos têm testes com árvores de valores esperadas (conexão, chunks,
movimento, entrada e inventário, requisições de item, criativo e crafting, entidades, StartGame, skin
e lista de jogadores, texto).

## 3. Alterações de formato por pacote

### Conexão e login

| Pacote | Alteração |
| --- | --- |
| `RequestNetworkSettingsPacket`, `NetworkSettingsPacket` | limiar uint16, algoritmo como enum uint16 (`0xffff` = sem compressão, mantido como `CompressionAlgorithm::NONE` no byte de enquadramento), novo perfil de recuperação SCTP (uint8). |
| `NetworkSettingsPacket::COMPRESSION_ALGORITHM_NONE` | nova constante com o valor do membro `None` no fio. |
| `ResourcePacksInfoPacket` | contagem em VarInt. |
| `ResourcePackStackPacket` | `editorPackTypes` como enum (byte) no lugar do booleano. |
| `ResourcePackClientResponsePacket` | status como variante marcada, lista de packs opcional. |
| `StartGamePacket` / `LevelSettings` | versão de migração do editor, oferta educacional em VarInt, regras com valores always-LE; chat gerenciado em bloco opcional `ServerJoinInformation`. |
| `LoginPacket` | sem alteração de layout (JWTs). |
| `ServerToClientHandshakePacket` | sem alteração (token opaco). |

### Chunks

| Pacote | Alteração |
| --- | --- |
| `LevelChunkPacket` | convertida para o layout Cereal: contagem de subchunks em VarInt, limite de requisição opcional (`CLIENT_REQUEST_FULL_COLUMN`), metadados de cache sempre presentes, `isClientBiomeUpdate`. |
| `SubChunkPacket` | entradas com campos opcionais por byte de presença, mapas de altura 16×16, posição central em inteiros fixos (`SubChunkPacketHeightMapInfo`). |
| `BiomeDefinitionListPacket` | mapa de índice de nome (uint16) para dados; verificado com os dados reais do `bedrock-data`. |

### Movimento e entrada

| Pacote | Alteração |
| --- | --- |
| `MovePlayerPacket` | byte de presença antes dos dados de teleporte. |
| `MoveActorDeltaPacket` | bytes de presença por campo, `FLAG_FORCE_COMPLETION`, campo de ticks. |
| `PlayerAuthInputPacket` | bandeiras como lista de valores definidos (`SWAP_OFFHAND = 65`, 66 bandeiras), campos opcionais com presença, `PlayerAuthInputVehicleInfo`. |
| `AnimatePacket` | origem do balanço como enum uint8 (`swingSource` continua sendo string, com `swingSourceName()/swingSourceId()`), campo opcional `hand`. |

### Inventário e itens

| Pacote | Alteração |
| --- | --- |
| `NetworkItemStackDescriptor` | id int16, contagem uint16, aux VarInt, variante de id de rede com presença (ZigZag), id de bloco VarInt, buffer. |
| `NetworkInventoryAction`, `InventoryTransactionPacket` | layout único; tipo como variante marcada; `handSlot` (`types\HandSlot`). |
| `ItemStackRequestPacket` | ações como variantes marcadas; `CRAFTING_DISC_PRESS` (18). |
| `ItemStackResponsePacket` | contêineres opcionais, id de rede só quando há itens, nome redigível. |
| `CraftingDataPacket` | receitas por tipo (`RECIPE_VECTORS`); ingredientes como variantes de descritor (`Empty`, `ItemName` com aux, `Molang`, `ItemTag`). |
| `CreativeContentPacket` | categoria uint8 nos grupos. |
| `MobEquipmentPacket` | slots em VarInt. |
| `PlayerEnchantOptionsPacket` | contagem do vetor fixo de 3 listas de encantamentos. |

### Entidades, jogadores e interface

| Pacote | Alteração |
| --- | --- |
| `SetActorDataPacket`, `AddActorPacket`, `AddPlayerPacket` | metadados com id VarInt, controle de variante e byte de tipo; `NOT_PICKABLE_FROM_INSIDE = 128`; dados de passageiro-de-bloco com presença. |
| `PlayerSkinPacket`, `PlayerListPacket` | `SerializedSkin` sem PlayFab ID, imagens como bytes com comprimento VarInt, tipos numéricos, cores como int32, peças com UUID de pack, bandeira de confiança e hash de perfil; lista de jogadores com entradas como variantes. |
| `TextPacket` | corpo como variante marcada; nome do jogador, mensagem, parâmetros e `Queue?` opcionais; XUID, plataforma e mensagem filtrada opcionais. |
| `AvailableCommandsPacket` | nível de permissão como enum uint8; lista de valores de subcomandos encadeados opcional. |
| `CommandRequestPacket` | versão do comando como int32 fixo (`CURRENT_CMD_VERSION`). |
| `CommandOriginData` | tipo como enum uint8 (`typeName()/typeId()`), ID de requisição e ID do jogador opcionais. |
| `CommandOutputPacket` | tipo de saída como enum int32, mensagens e parâmetros opcionais, `rawMessage` opcional por mensagem. |
| `CommandBlockUpdatePacket` | alvo como variante marcada; novo booleano `lastOutputIsRawMessage`. |
| `SetScorePacket` | entradas como variantes marcadas (remoção, jogador, entidade, jogador falso); `type` derivado da primeira entrada na decodificação. |
| `SetScoreboardIdentityPacket` | ID do jogador com byte de presença por entrada. |
| `ClientboundMapItemDataPacket` | tipos de atualização como campos opcionais; pixels e cores como inteiros ARGB little-endian; campos de `MapTrackedObject` anuláveis. |
| `StructureBlockUpdatePacket` | nome como string redigível, modo de redstone em VarInt sem sinal, novo booleano `keepStructureVoid`. |
| `StructureTemplateDataRequestPacket` | sem alteração de layout (verificado). |

### Outros pacotes

| Pacote | Alteração |
| --- | --- |
| `TransferPacket` | novos campos opcionais `gatheringsConfiguration` e `serverTransferSettings`. |
| `PlaySoundPacket` | contagem de repetições, `bypassListenerRangeCheck`, posição de reprodução, atraso inicial e opções de anexação. |
| `AnvilDamagePacket` | quantidade de dano removida; só a posição. |
| `DimensionDataPacket` / `DimensionData` | `Pack Id` (UUID), `Default Biome`, altura e renderização de nuvens. |
| `UpdateSoundData`, `PlayerVideoCapturePacket`, `PlayerUpdateEntityOverridesPacket`, `PlayerLocationPacket` | payloads como variantes marcadas. |
| `ClientMovementPredictionSyncPacket` | bandeiras como vetor de bytes, caixa delimitadora e atributos de movimento como vetores contados. |
| `ServerboundDiagnosticsPacket` | categorias de sistema opcionais; posição e dimensão opcionais nas entidades. |
| `DataStore*` | nomes de variáveis planos com valores primitivos e contagem por variável. |
| `PartyChangedPacket`, `ClientCameraAimAssistPacket`, `ClientboundDebugRendererPacket`, `SendPartyDestinationCookiePacket`, `ServerboundDataDrivenScreenClosedPacket` | campos opcionais e enums em bytes conforme os esquemas. |
| `CameraPreset` | `applyInheritedStartingRotation` e `startingRotation`. |
| `EditorNetworkPacket` | nome e dados da variante como strings no lugar de NBT. |

## 4. Verificação com os dados reais

O plugin `tools/todium-schema-check` codifica os pacotes que o servidor monta durante o login a
partir dos arquivos do `bedrock-data` e os valida com os esquemas. Resultado com o `bedrock-data`
1.26.30 e os esquemas da 1.26.70:

```
BiomeDefinitionListPacket: OK (7481 bytes)
AvailableActorIdentifiersPacket: OK (8844 bytes)
CraftingDataPacket: OK (353867 bytes)
ItemRegistryPacket: OK (107223 bytes)
AvailableCommandsPacket: OK (3045 bytes)
NetworkSettingsPacket: OK (11 bytes)
```

O servidor também foi iniciado neste ambiente (sem cliente): carrega a configuração, gera o mundo,
sobe a interface de rede e encerra normalmente.

## 5. Alterações visíveis para plugins

* `CommandRequestPacket::$version` passou de `string` para `int` (`CommandRequestPacket::CURRENT_CMD_VERSION`).
* `AnvilDamagePacket::create()` não recebe mais a quantidade de dano.
* `EditorNetworkPacket::create()` recebe `rawVariantName` e `rawVariantData` no lugar de um `CacheableNbt`.
* `ServerboundDataDrivenScreenClosedPacket`: `closeReason` é um `int` (`REASON_*`) e `getFormId()` retorna `?int`.
* `ClientboundUpdateSoundDataPacket`: novos métodos `setVolume()`, `setPitch()`, `setFade()`, `setSeekSeconds()` e os getters correspondentes.
* `MapTrackedObject::$actorUniqueId` e `$blockPosition` são anuláveis; `MapDecoration` usa cores ARGB.
* `DataStoreUpdate` e `DataStoreChange` usam nome de variável plano e `DataStoreUpdateValue`.
* `CraftingDataCache` converte descritores numéricos de ingrediente para nomes de item antes de
  codificar; descritores `IntIdMetaItemDescriptor` não podem mais ser gravados em receitas.
* `CompressionAlgorithm::NONE` continua sendo 255 (byte de enquadramento); o valor 0xffff do
  `NetworkSettingsPacket` é `NetworkSettingsPacket::COMPRESSION_ALGORITHM_NONE`.

## 6. Limites e pendências

* **Sem cliente real.** Nenhum teste de conexão, login, movimento, inventário ou persistência foi
  feito com um cliente 1.26.70. Os esquemas da Mojang são a referência usada.
* **`bedrock-data` 1.26.30.** Não há versão oficial do `bedrock-data` para 1.26.70 (os dados são
  extraídos do cliente). Blocos, itens, receitas, biomas e sons novos da 1.26.70 não estão
  disponíveis; o conteúdo da 1.26.30 continua correto.
* **Pacotes novos (IDs 351 a 367)** têm classe e ID, mas sem serializador: `SetPlayerFurnaceOptions`,
  `RecordStarted`, `ClientboundMatchmakingState`, `ServerboundStonecutterSetRecipe`,
  `ClientboundStonecutterSetRecipe`, `ServerboundMatchmakingCancel`, `SetPassengerOfBlock`,
  `ServerboundCursorItemDrag`, `ClientboundPlayAudioContent`, `ServerboundRegisterAudioContent`,
  `Chat`, `ServerboundRequestOnlineMusicPlayback`, `ClientboundOnlineMusicPlaybackResponse`,
  `PlayerToggleArmorVisibilityRequest`, `ClientboundMusicPlaybackFailure`, `VirtualContainerOpen`,
  `VirtualContainerClose` e `GraphicsOverrideParameter`. O servidor não os envia nem os trata.
* **Pacotes não convertidos** (listados com o motivo em `PacketSamples::EXCLUDED`):
  `LegacyTelemetryEventPacket` (obsoleto, com 22 payloads marcados), `PrimitiveShapesPacket`
  (dados extras das formas como variantes), `CameraSplinePacket` e `CameraAimAssistPresetsPacket`
  (layout de câmera alterado). Nenhum deles é usado pelo servidor.
* **Ambiguidades dos esquemas.** Em `LevelEventGenericPacket` e `StructureTemplateDataResponsePacket`
  os esquemas não esclarecem o formato do NBT bruto (com ou sem cabeçalho, com ou sem byte de
  presença); o formato que o PocketMine-MP usava foi mantido. Em `CameraPresetsPacket` o esquema
  descreve um único preset onde o pacote sempre carregou uma lista; a lista foi mantida.
* **`LevelChunkPacket` em modo de requisição** grava zero como contagem de subchunks, como o
  PocketMine-MP faz; o cliente 1.26.70 preenche pelo pedido de subchunks.
