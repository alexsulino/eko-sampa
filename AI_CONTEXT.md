# AI_CONTEXT.md — Eko Sampa

Este documento consolida a memoria arquitetural permanente do projeto **Eko Sampa** com base no estado atual comprovado em codigo e documentacao oficial.

## 1) Escopo e fonte de verdade

- Este arquivo descreve **somente** o estado atual comprovado.
- Fontes usadas para consolidacao:
  - `README.md`
  - `MANUAL.md`
  - `INSTALL.md`
  - `CHECKLIST-MVP.md`
  - `CHANGELOG.md`
  - `docs/README.md` e arvore `docs/**`
  - codigo-fonte em `eko-sampa.php`, `includes/**`, `views/**`, `templates/**`, `assets/**`, `bin/**`
- Regra de precedencia para manutencao:
  - Em caso de conflito, o **codigo-fonte** e a implementacao vigente prevalecem para comportamento real.
  - Divergencias devem ser registradas explicitamente neste arquivo e resolvidas antes de mudancas de comportamento.

## 2) Identidade do produto (estado atual)

- Plugin WordPress para operacao de producao grafica com app frontend-first.
- Dominio principal implementado:
  - clientes
  - servicos e campos dinamicos
  - templates visuais em `json_data`
  - ordens
  - renderizacao/preview/impressao
- Dominio adicional implementado:
  - experiencia publica (`/eko-sampa/`)
  - sessao convidada e derivacao de template
  - quick print
  - analytics/observabilidade operacional
  - administracao de usuarios/capacidades Eko
  - bridge opcional com WooCommerce
  - aba admin WC: vinculo N:N produto-template (`Eko_Sampa_Wc_Product_Templates`)

## 3) Arquitetura em camadas

Fluxo macro consolidado:

`Plugin Bootstrap`  
-> `Core`  
-> `Services`  
-> `Models`  
-> `REST`  
-> `Frontend`  
-> `Admin`  
-> `Views`  
-> `Templates`  
-> `Assets`

### 3.1 Plugin Bootstrap

- Arquivo: `eko-sampa.php`
- Responsabilidades comprovadas:
  - define constantes (incluindo versao do plugin e DB)
  - registra ciclo de ativacao
  - inicializa bootstrap principal
  - aciona carregamento das classes do plugin

### 3.2 Core

- `includes/class-plugin.php` (`Eko_Sampa_Plugin`)
  - composicao/orquestracao dos modulos
- `includes/class-database.php` (`Eko_Sampa_Database`)
  - schema, migracoes, garantia de tabelas
- `includes/class-assets.php` (`Eko_Sampa_Assets`)
  - registro/enqueue de scripts e estilos
- `includes/class-router.php` (`Eko_Sampa_Router`)
  - rotas/paginas de administracao
- `includes/class-frontend-router.php` (`Eko_Sampa_Frontend_Router`)
  - rewrites e renderizacao de views frontend

### 3.3 Services

Servicos e orquestradores principais (estado implementado):

- acesso/governanca:
  - `Eko_Sampa_Roles` (`includes/class-roles.php`)
  - `Eko_Sampa_Capabilities` (`includes/class-capabilities.php`)
  - `Eko_Sampa_Admin_Redirect` (`includes/class-admin-redirect.php`)
  - `Eko_Sampa_User_Admin` (`includes/class-user-admin.php`)
- integracao de entrada:
  - `Eko_Sampa_Shortcodes` (`includes/class-shortcodes.php`)
  - `Eko_Sampa_Rest_Api` (`includes/class-rest-api.php`)
  - `Eko_Sampa_Wc_Bridge` (`includes/class-wc-bridge.php`, opcional)
  - `Eko_Sampa_Wc_Product_Templates` (`includes/class-wc-product-templates.php`, opcional)
  - `Eko_Sampa_Template_Product` (`includes/class-template-product.php`, junction N:N)
- experiencia publica:
  - `Eko_Sampa_Public_Experience` (`includes/class-public-experience.php`)
  - `Eko_Sampa_Public_Experience_Service` (`includes/class-public-experience-service.php`)
  - `Eko_Sampa_Public_Analytics` (`includes/class-public-analytics.php`)
- render/storage/impressao:
  - `Eko_Sampa_Template_Renderer` (`includes/class-template-renderer.php`)
  - `Eko_Sampa_Render_Schema` (`includes/class-render-schema.php`)
  - `Eko_Sampa_Upload_Service` (`includes/class-upload-service.php`)
  - `Eko_Sampa_Storage_Manager` (`includes/class-storage-manager.php`)
  - `Eko_Sampa_Storage_Audit` (`includes/class-storage-audit.php`)
  - `Eko_Sampa_Order_Completed_Snapshot` (`includes/class-order-completed-snapshot.php`)
  - `Eko_Sampa_Quick_Print_Job` (`includes/class-quick-print-job.php`)
  - `Eko_Sampa_Placeholder_Tokens` (`includes/class-placeholder-tokens.php`)
- derivacao de templates:
  - `Eko_Sampa_Template_Derivation` (`includes/class-template-derivation.php`)

### 3.4 Models

- Base:
  - `Eko_Sampa_Model_Base` (`includes/class-model-base.php`)
- Entidades:
  - `Eko_Sampa_Client` (`includes/class-client.php`)
  - `Eko_Sampa_Service` (`includes/class-service.php`)
  - `Eko_Sampa_Service_Field` (`includes/class-service-field.php`)
  - `Eko_Sampa_Template` (`includes/class-template.php`)
  - `Eko_Sampa_Order` (`includes/class-order.php`)

### 3.5 REST

- Namespace comprovado: `eko-sampa/v1`
- Classe central: `includes/class-rest-api.php`
- Familias de endpoint comprovadas no codigo:
  - internals/me/health
  - public catalog/session/telemetry
  - clients/services/service fields/templates/orders
  - lookups (`order-form`)
  - gallery
  - quick print
  - thumbnail/placeholders

## 4) Frontend, Admin, Views, Templates, Assets

### 4.1 Frontend

- Rotas virtuais comprovadas (exemplos):
  - `/eko-sampa/`
  - `/eko-sampa_dashboard/`
  - `/eko-sampa_login/`
  - `/eko-sampa_clients/`
  - `/eko-sampa_services/`
  - `/eko-sampa_templates/`
  - `/eko-sampa_editor/`
  - `/eko-sampa_orders/`
  - `/eko-sampa_profile/`
  - `/eko-sampa_print/{id}/`
- Shortcodes comprovados:
  - `[eko_sampa_shell view="..."]`
  - `[eko_sampa_login]`

### 4.2 Admin

- Menu/telas administrativas em `views/admin-*.php`
- Diagnosticos e painis operacionais expostos no admin router.
- Gestao de usuarios Eko implementada em `class-user-admin.php`.

### 4.3 Views e Templates

- Frontend shell e paginas:
  - `views/frontend-shell.php`
  - `views/frontend-login.php`
  - `views/frontend-public-home.php`
  - `views/frontend-print.php`
  - `views/frontend-guest-editor-wrap.php`
  - `views/frontend-guest-session-expired.php`
- CRUD:
  - `views/crud/*.php`
- Partials:
  - `views/partials/*.php`
  - `views/partials/public-experience/*.php`
- Template base:
  - `templates/frontend-blank.php`

### 4.4 Assets

- JS principais:
  - `assets/js/frontend-app.js`
  - `assets/js/editor-canvas.js`
  - `assets/js/public-home.js`
  - `assets/js/eko-canvas-renderer.js`
  - `assets/js/eko-visual-render-contract.js`
  - `assets/js/eko-thumbnail-export.js`
  - `assets/js/eko-print-mount.js`
  - `assets/js/admin.js`
- CSS principais:
  - `assets/css/frontend.css`
  - `assets/css/admin.css`
  - `assets/css/eko-design-system.css`
  - `assets/css/eko-print.css`
  - `assets/css/eko-templates-gallery.css`
- Dependencias externas registradas por enqueue:
  - Tailwind CDN
  - Alpine.js
  - Interact.js
  - Sortable.js

## 5) Fluxos criticos comprovados

### 5.1 Fluxo CRUD autenticado

1. Usuario autenticado acessa shell frontend.
2. JS frontend consulta `eko-sampa/v1/*`.
3. REST valida nonce/capability/permissao.
4. Models persistem/consultam nas tabelas `eko_sampa_*`.
5. Views renderizam listagens/detalhes com estados de UI.

### 5.2 Fluxo do editor

1. Abertura do editor com `template_id`.
2. `editor-canvas.js` manipula layout em memoria e canvas DOM.
3. Persistencia de `json_data` via REST (com limites de payload).
4. Uso de galeria/upload quando necessario.

### 5.3 Preview e impressao

1. Ordem usa template + `dynamic_data_json`.
2. `Template_Renderer` gera HTML.
3. Preview e print aplicam sanitizacao (`wp_kses_post`, conforme docs e changelog).
4. Print ocorre em pagina isolada.

### 5.4 Publico/convidado e quick print

1. Catalogo publico exibe templates aptos.
2. Usuario inicia sessao derivada (quando permitido).
3. Editor convidado trabalha com token de sessao.
4. Quick print usa fluxo de jobs dedicado.

## 6) Persistencia e integridade (estado atual)

- Banco:
  - tabelas proprias `wp_eko_sampa_*`
  - migracoes versionadas por constante `EKO_SAMPA_DB_VERSION` (atual: **1.0.13**) e opcao `eko_sampa_db_version`
  - relacao N:N WooCommerce: `wp_eko_sampa_template_products` (`template_id`, `product_id`, `priority`, `is_default`, `created_at`)
  - campo legado `eko_sampa_templates.product_id` mantido por compatibilidade (backfill para a tabela N:N na migracao 1.0.13)
- Filesystem (`Eko_Sampa_Storage_Manager` — unica camada de paths):
  - raiz: `uploads/eko-sampa/`
  - galeria: `users/user-{id}/gallery/` (+ legado `galeria/user-{id}/`)
  - thumbnail template (resolucao com fallback, sem migracao fisica):
    - canonico: `templates/{template_id}/thumbnail.jpg`
    - fallback: `users/user-{id}/templates/{id}.jpg`
    - fallback legado: `eko-sampa/templates/{id}.jpg`
  - sessao de personalizacao (pre-checkout): `sessions/{session_token}/` (`customization.json`, `preview.jpg`, `artwork.png`)
  - snapshot pedido WooCommerce: `orders/{wc_order_id}/` (mesmos artefatos; imutavel apos checkout)
  - Eko OS (legado, preservado): `users/user-{id}/completed-orders/order-{eko_order_id}/`
- Integridade/diagnostico:
  - classes dedicadas de schema, drift, repair e auditoria storage
  - relatorios operacionais em telas admin e endpoints internos

### 6.1 Entidades de dominio (WooCommerce — decisoes aprovadas)

- **Template:** patrimonio permanente (`json_data` em DB); nunca alterado durante compra.
- **Produto WooCommerce:** comercial apenas (preco, estoque); sem logica de personalizacao propria.
- **Personalizacao:** instancia derivada (`Template_Derivation`); alteracoes do cliente nao mutam o master.
- **Relacao produto-template:** N:N via `wp_eko_sampa_template_products` (nao usar `product_id` como regra definitiva).
- **Persistencia:** sessao temporaria em `sessions/{token}/` → migracao para `orders/{wc_order_id}/` ao criar pedido WC.
- **Eko OS:** consumidor opcional sob demanda (nao criar OS automaticamente para todo pedido WC).
- **Admin WC (Fase 3):** aba "Eko Sampa" na edicao do produto; view com `edit_products`; save com `edit_products` + cap Eko (`manage_eko_templates` ou `manage_eko_platform` ou `manage_options`); consulta storefront futura via `Eko_Sampa_Template_Product::get_templates_by_product()`.
- **Storefront WC (Fase 4):** botao "Personalizar" na pagina do produto → modal fullscreen → iframe do editor (`eko_wc_embed=1`) → fork de sessao independente (`template_type=session`, `parent_template_id=source`); fonte de templates: junction `template_products` (master/user com `allow_personalization=1`); REST novos: `GET /wc/products/{id}/templates`, `POST /wc/products/{id}/session` (nonce `wp_rest`); finalizacao: `Eko_Sampa_Customizer_Service::persist_session_snapshot()` → `sessions/{token}/customization.json` + referencia em `WC()->session` (sem carrinho/checkout nesta fase); logica WC fora de `Eko_Sampa_Template` e sem alterar `editor-canvas.*` nem REST `/templates`, `/gallery`, `/public`.
- **Storefront WC (Fase 4.1 — hardening):** bridge `wc-editor-sync-bridge.js` no wrap iframe (`postMessage` `eko_sampa_request_sync` → `sessionAutosaveFlush()` → `eko_sampa_sync_completed` antes do finalize); session row `product_id` = catalog WC product id (contexto apenas, junction continua fonte oficial); `validate_session_for_finalize()` com erros especificos (`session_invalid`, `session_expired`, `session_ownership`, `template_unlinked`); `Template_Product::resolve_catalog_product_id()` (variation → parent); GET templates com rate limit `eko_sampa_wc_tpl_list_{client}` (30/min) + produto `publish` + `is_visible()`; feedback inline no modal (sem `alert`).

## 7) Seguranca e controle de acesso

- REST com nonce WP (`wp_rest`) + validacao de capabilities.
- Predicados de ownership por model e por endpoint.
- Bloqueios por status operacional/quota aplicados em camadas de capacidade.
- Integracao WooCommerce e opcional; nao e requisito para funcionamento do core.

## 8) Invariantes arquiteturais (nao quebrar)

- Reutilizar classes/services existentes antes de criar novas implementacoes.
- Nao duplicar regra de negocio em camada paralela.
- Preservar fluxo frontend-first e namespace REST atual.
- Preservar contrato de renderizacao (editor -> renderer -> print/thumbnail) sem segunda implementacao concorrente.
- Preservar verificacoes de permissao e ownership em REST e models.
- Toda operacao de arquivo deve passar por `Eko_Sampa_Storage_Manager` (sem arvores paralelas).
- Excluir template nunca deve apagar snapshots de pedidos existentes (`orders/` ou `completed-orders/`).

## 9) Divergencias registradas (documentacao vs codigo)

### Divergencia A — posicionamento de escopo "MVP"

- Evidencia em documentacao:
  - `README.md` descreve stack/arquitetura "frozen for MVP".
- Evidencia no codigo/changelog:
  - `CHANGELOG.md` mostra expansao significativa apos `1.0.0` (public funnel, quick print, analytics, user admin/capabilities, hardening de sessao).
  - classes correspondentes estao implementadas em `includes/`.
- Consolidacao neste arquivo:
  - o estado atual vai alem do MVP inicial e inclui os modulos adicionais comprovados no codigo.

### Divergencia B — documentos legados em `docs/` vs arvore consolidada

- Evidencia em documentacao:
  - `docs/README.md` informa que arquivos legados na raiz de `docs/` funcionam como redirecionamento.
- Risco:
  - leitura isolada de arquivo legado pode omitir evolucoes recentes.
- Consolidacao neste arquivo:
  - considerar `docs/README.md` + subarvore `docs/**` como referencia tecnica principal, sempre validada no codigo.

## 10) Protocolo de atualizacao deste arquivo

Este arquivo deve ser atualizado sempre que houver mudancas estruturais relevantes em:

- bootstrap/core/services/models/rest/frontend/admin/views/templates/assets;
- regras de permissao/capability/ownership;
- fluxos criticos (editor, render/print, quick print, publico/convidado);
- estrutura de dados, migracoes ou storage;
- contratos de integridade/diagnostico.

Checklist minimo para atualizar:

1. validar comportamento no codigo alterado;
2. revisar se existe divergencia nova com docs oficiais;
3. atualizar secoes afetadas neste `AI_CONTEXT.md`;
4. registrar divergencias explicitamente (sem assumir comportamento).

## 11) Declaracao de confiabilidade

- Itens deste documento foram consolidados por leitura de documentacao oficial e inspecao do codigo-fonte atual.
- Quando houver conflito entre textos de docs e implementacao, este arquivo deve manter a divergencia registrada ate decisao explicita do mantenedor.
