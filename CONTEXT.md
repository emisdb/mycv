# CONTEXT.md - Portfolio Domain Model

## Purpose and Scope

This document captures the current domain model for portfolio based on code in:
- `app/Models`
- `database/migrations`
- `graphql/schema.graphql`
- `app/Repositories`, `app/Services`, `app/Components`

It is intended as a practical source of truth for terminology and relationship decisions.

### Confidence Legend
- **Confirmed**: Directly present in model/migration/schema code.
- **Inferred**: Implied by naming, relation methods, or usage patterns.
- **Unknown**: Not derivable from current code without external clarification.

## System Snapshot

- **Framework**: Laravel application with Eloquent models and migrations (**Confirmed**).
- **API Surface**: GraphQL via Lighthouse at `graphql/schema.graphql` (**Confirmed**).
- **Presentation Stack**: MVC + Livewire is stated in `AGENTS.md` and folder layout (`app/Http/Livewire`) (**Confirmed from project docs/structure**).
- **Primary domain**: Personal portfolio/CV knowledge graph: projects, ideas, topics, publication grouping, localized text (**Confirmed from schema + models + migrations**).

## Domain Glossary

- **Topic**: Hierarchical classification node used to organize topics and ideas (**Confirmed**).
- **Idea**: Atomic content/concept linked to one topic; can relate to other ideas and projects (**Confirmed**).
- **Project**: Time-bounded portfolio unit (`start`, `finish`) linked to many ideas (**Confirmed**).
- **ProjectToIdea**: Join entity linking projects and ideas (**Confirmed**).
- **IdeaToIdea**: Directed join entity linking parent idea to child idea; includes a relation name (`name`) (**Confirmed**).
- **Publish**: Publication channel/status bucket referenced by sketches (**Inferred from naming + FK usage**).
- **Sketch**: Ordered item connecting a publish record with an idea (`ord`) (**Confirmed**).
- **Language**: Locale metadata (`name`, `locale`) for content localization (**Confirmed**).
- **Txt**: Localized text body tied to an idea and a language (**Confirmed**).
- **Feature**: Simple named dictionary of capabilities/flags (`name`, `description`) (**Confirmed**).

## Bounded Contexts

### 1) Knowledge Taxonomy
- Main concepts: `Topic`, `Idea`, `IdeaToIdea`.
- Responsibilities:
  - Manage hierarchical topic tree.
  - Attach ideas to topics.
  - Build idea graph (idea-to-idea directed relations).

### 2) Portfolio Projects
- Main concepts: `Project`, `ProjectToIdea`.
- Responsibilities:
  - Store projects with time range semantics.
  - Link projects to supporting ideas.

### 3) Publication Composition
- Main concepts: `Publish`, `Sketch`.
- Responsibilities:
  - Group ideas under a publish record.
  - Preserve order via `sketches.ord`.

### 4) Localization / Text Content
- Main concepts: `Language`, `Txt`.
- Responsibilities:
  - Represent available locales.
  - Store localized long-form text for ideas.

### 5) Parsing / Rendering Helpers
- Main concepts: `App\Services\DataParser`, `App\Components\DataParser`.
- Responsibilities:
  - Parse custom inline markup into structured blocks (badge/link/pop/list).
  - Resolve popup references by lookup in feed data.
  - Home feed content (paragraphs + cards) is stored in git-tracked `resources/data/home.json`, read and written by `App\Services\HomeFeedService` (edited at `/admin/home`).

## Entity Catalog

## `Topic`
- **Table**: `topics`.
- **Attributes (migration)**: `id`, `name(32)`, `description(128)`, `parent` (nullable), timestamps.
- **Eloquent relations**:
  - `topics()` -> hasMany self by `topic_id`.
  - `topic()` -> belongsTo self by `topic_id`.
  - `ideas()` -> hasMany `Idea` by `topic_id`.
  - recursive helpers: `descendants()`, `descend_counts()`, `descend_ideas()`.
- **Important mismatch**: migration column is `parent`, model/GraphQL use `topic_id` (**Confirmed inconsistency**).

## `Idea`
- **Table**: `ideas`.
- **Attributes**: `id`, `name(64)`, `description(256)`, `topic_id` FK, timestamps.
- **Relations**:
  - belongsTo `Topic`.
  - hasOne `Txt` (`text()`).
  - belongsToMany `Idea` via `idea_to_idea` (`pidea_id` -> `cidea_id`).
  - belongsToMany `Project` via `project_to_ideas`.

## `Project`
- **Table**: `projects`.
- **Attributes**: `id`, `name`, `start`, `finish`, timestamps.
- **Relations**:
  - hasMany `ProjectToIdea` (`idea()`, singular naming).
  - belongsToMany `Idea` (`ideas()`).
- **Notes**:
  - `start` comment indicates month offset from Dec 1989.
  - migration uses `->nullable` without parentheses on `name` (likely defect).

## `ProjectToIdea`
- **Table**: `project_to_ideas`.
- **Attributes**: `id`, `project_id`, `idea_id`, timestamps.
- **Role**: Join model for project-idea many-to-many.

## `IdeaToIdea`
- **Table**: `idea_to_idea`.
- **Attributes**: `id`, `name(32)`, `pidea_id`, `cidea_id`, timestamps.
- **Role**: Directed relation from parent idea to child idea with relation label (`name`).
- **Notes**: model relation methods appear inconsistent with table intent (`children()` maps directly to `Idea` by `pidea_id`) (**Confirmed risk**).

## `Publish`
- **Table**: `publishes`.
- **Attributes**: `id`, `name(64)`, timestamps.
- **Role**: Publication grouping metadata (exact business semantics unknown).

## `Sketch`
- **Table**: `sketches`.
- **Attributes**: `id`, `publish_id`, `idea_id`, `ord`, timestamps.
- **Role**: Ordered mapping of ideas inside a publication context.

## `Language`
- **Table**: `languages`.
- **Attributes**: `id`, `name(32)`, `locale(5)`.
- **Model behavior**: timestamps disabled.

## `Txt`
- **Table**: `txts`.
- **Attributes**: `id`, `idea_id`, `language_id`, `txt`, timestamps.
- **Role**: Localized content body for an idea/language pair.

## `Feature`
- **Table**: `features`.
- **Attributes**: `id`, `name(32)` unique, `description(128)`.
- **Model behavior**: timestamps disabled.

## Relationship Map

- `Topic (1) -> (N) Topic` self hierarchy (intended parent/children tree).
- `Topic (1) -> (N) Idea`.
- `Idea (1) -> (1?) Txt` in model, but migration allows many per idea across languages (effectively `Idea (1) -> (N) Txt`) (**Confirmed mismatch**).
- `Idea (N) <-> (N) Project` via `project_to_ideas`.
- `Idea (N) <-> (N) Idea` via directed join `idea_to_idea` (`pidea_id`, `cidea_id`).
- `Publish (1) -> (N) Sketch` (implied by FK).
- `Idea (1) -> (N) Sketch` (implied by FK).
- `Language (1) -> (N) Txt` (implied by FK).

## Persistence Model Notes (Migrations)

- Foreign keys mostly declared through `foreignIdFor(...)`.
- Explicit FK constraints in `idea_to_idea` migration use `->change()` after `foreign(...)`, which is atypical and potentially invalid depending on Laravel version (**Confirmed risk**).
- No unique composite constraints detected on join tables (`project_to_ideas`, `idea_to_idea`, `txts`) to prevent duplicates (**Confirmed**).
- Topic hierarchy index is on `parent` column, but model expects `topic_id` (**Confirmed inconsistency**).

## GraphQL Contract

File: `graphql/schema.graphql`

### Queries
- `topics: [Topic!]! @paginate`
- `topic(id: ID!): Topic @find`

### Mutations
- `createTopic(name, description, topic_id): Topic! @create`
- `createIdea(name, description, topic_id): Idea! @create`

### Type-level mapping
- `Topic` exposes self relations and recursive helpers:
  - `topic`, `topics`, `descendants`, `descend_counts`, `descend_ideas`, `ideas`.
- `Idea` exposes `topic`.

### Contract Risks
- GraphQL uses `topic_id`; migration defines `topics.parent` instead (**Confirmed inconsistency**).
- GraphQL currently exposes only a subset of domain entities (no Project/Publish/Sketch/Txt/Language operations) (**Confirmed**).

## Repositories, Services, and Supporting Domain Logic

### `app/Repositories/ProjectRepository.php`
- Contains standard project fetch/insert methods.
- Also contains unrelated stock/order SQL over tables like `wp_os_products`, `crm_contracts` with `Order::$paidStatuses`.
- This appears to be copied cross-domain code and likely not part of portfolio bounded contexts (**Confirmed risk**).

### `app/Services/IndexService.php`
- Resolves configured topic path (`config('sys.proj.*')`) to an index topic id.
- Retrieves child ideas/topics for a resolved node.
- Encodes implicit invariant: each configured path corresponds to a unique topic chain.

### `app/Services/DataParser.php` and `app/Components/DataParser.php`
- Parse lightweight custom markup:
  - `@` => badge
  - `a` prefix => link
  - default => popup reference
  - service variant also supports list blocks (`i` + `[[...]]`).
- Popup resolution uses feed `name` lookup and embeds parsed nested text payload.

### `app/Components/RepDispatcher.php`
- String key dispatch to repository classes in `App\Models\Repositories`.
- Supports normal and multilevel repository dispatch (`lang`, `feat`, `idea`, `topic`, `proj`).

## Key Domain Rules and Invariants

- Ideas are topically scoped via `ideas.topic_id` (**Confirmed**).
- Projects represent timeline spans using integer counters (`start`, `finish`) with a custom epoch comment (**Confirmed**).
- Sketch ordering within a publish context is controlled by `ord` (**Confirmed**).
- Topic and idea traversal rely on recursive self-relation patterns (**Confirmed**).
- Expected but unenforced invariants:
  - no duplicate project-idea edges,
  - no duplicate idea-idea edges,
  - one text per `(idea_id, language_id)` pair.

## Confirmed Inconsistencies / Risks

1. `topics` migration uses `parent`; models/schema expect `topic_id`.
2. `Idea::text()` is `hasOne`, but schema supports multilingual text table (`txts`) suggesting `hasMany`.
3. `projects.name` nullable declaration likely broken (`->nullable` vs `->nullable()`).
4. `idea_to_idea` migration FK declarations use unusual `->change()` on foreign key builder.
5. `app/Repositories/ProjectRepository.php` contains non-domain legacy SQL and an undefined `Order` dependency in this context.

## Unknowns Requiring Clarification

- Business semantics of `Publish` names (status, channel, release, or document type).
- Whether `IdeaToIdea.name` is edge type taxonomy or presentation label.
- Canonical meaning of project time units (months only?) and validation boundaries.
- Whether topic tree should use `parent` or `topic_id` as canonical parent key.

## Quick Navigation

- Domain models: `app/Models`
- Core migrations: `database/migrations/2023_02_27_212416_create_features_table.php`, `database/migrations/2023_02_28_213628_create_topics_table.php`, `database/migrations/2023_02_28_213731_create_ideas_table.php`, `database/migrations/2023_03_03_204325_create_sketches_table.php`, `database/migrations/2023_03_03_212825_create_txts_table.php`, `database/migrations/2023_03_11_174012_create_projects_table.php`, `database/migrations/2023_03_11_174108_create_project_to_ideas_table.php`, `database/migrations/2023_04_05_210550_create_create_table_idea_to_ideas_table.php`
- GraphQL schema: `graphql/schema.graphql`
- Domain access services: `app/Services/IndexService.php`
- Parsing components/services: `app/Components/DataParser.php`, `app/Services/DataParser.php`
- Repository dispatch: `app/Components/RepDispatcher.php`
