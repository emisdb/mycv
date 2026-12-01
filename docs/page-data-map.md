# Page → Data Map

How the MySQL tables (db `mycv`) are organized and which records feed each page of the portal.
Row counts are a snapshot taken from the live DB (Nov 2026).

## 1. Storage model

The schema is a generic **topic/idea graph**, not one table per entity. Meaning comes from *where* a record sits in the topic tree.

| Table | Rows | Role |
|---|---|---|
| `topics` (`id, name, description, topic_id`) | ~180 | Self-referencing tree (`topic_id` = parent). Acts as categories / "field names". |
| `ideas` (`id, name, description, topic_id`) | ~710 | The actual content records. Each belongs to one topic. `description` holds text, HTML, icon class or image filename. |
| `idea_to_idea` (`pidea_id → cidea_id`) | 294 | Idea-to-idea links (e.g. skill → its icon, tech → its "short"). Model: `Idea::ideas()`. |
| `projects` (`id, name, start, finish`) | 32 | Projects. `start`/`finish` are int dates (formatted by `App\Components\DateFormat`). |
| `project_to_ideas` (`project_id, idea_id`) | 558 | Tags a project with ideas (skills used, type, tech, client, details). Model: `Project::ideas()`. |
| `txts` (`idea_id, language_id, txt`) | 9 | Translated/long text for an idea. `Idea::text()`; feeds use `language_id = 1`. |
| `languages` (`name, locale`) | 4 | Languages for `txts`. |
| `features` | 3 | Demo CRUD (`/main`). |
| `publishes`, `sketches` | 0 | Unused (planned publishing). |
| `users`, `password_resets`, `personal_access_tokens`, `failed_jobs`, `migrations` | – | Laravel infrastructure / auth. |

### Topic tree (roots and meaningful branches)

```
1   technology                 ← Skills page
    10 backend, 11 Project Management, 12 Programming languages,
    13 Database management, 15 Embedded, 117 Web Marketing Platforms, 158 frontend
    129 Application Management (under 10)
21  projects
    22 Individual projects     ← one sub-topic per project (50 gcn mail, 64 Termofit web, …)
    23 Team corporate projects ← one sub-topic per project (41 Pinga, 57 outsystems, …)
        └─ each project topic may have children: `slides`, `job`, `projects`
    28 proj_emp_type           ← ideas "individual" / "team"
    30 technology              ← project tech category (name + description = label)
24  pictures
    25 technologies            ← icon per skill (fa-class or image file), linked via idea_to_idea
    83 education               ← pictures for education items
29  shorts                     ← short tech labels attached to project tech ideas
31  clients                    ← one sub-topic per client; ideas name/link/location/industry/…
82  education                  ← Education page
    101 University, 113 Certificates, 102 etc (extra key/value props, excluded from list)
120 index / 138 structure      ← dictionary/meta descriptions of project fields (project_name,
                                 project_client, project_type, …) used by admin/API
2   phrase, 6 laravel, 26 bookmarks  ← misc notes, not used by public pages
```

Note: several feeds hard-code topic IDs (`Projects::TYPE=28, TECH=30, SHORTS=29, DETAILS=21, CLIENTS=31`). Renumbering topics breaks pages.

## 2. Public pages

### `/` — Home (`MainController@home` → `pages.indexx`)
**No DB.** `FeedInterface` is bound to `App\Models\Feeds\Index` (AppServiceProvider), which reads `resources/data/home.json` (git-tracked) through `App\Services\HomeFeedService`: paragraphs of mini-markup and experience cards (`exp.general`, `exp.php`, …) with dialog content. `DataParser` splits it into cards and dialogs. Edited at `/admin/home` (auth).

### `/skills`, `/skills/{type}` — Skills (`Feeds\Skills` → `pages.skills`)
1. Root topic `name='technology' AND topic_id IS NULL` (id 1); all descendant topic IDs via `TopicRepository::getSubIds`.
2. `ideas` in those topics, except ideas named `sort`.
   - Category = idea's topic (`c_id, c_name, c_desc`).
   - Category order = `description` of the idea named `sort` inside that topic.
   - Text = `txts.txt` (language 1) if present, else `ideas.description`.
   - Icon (`pic`) = linked idea (`idea_to_idea`) whose topic is `technologies` (25).
3. Experience period: min `projects.start` / max `projects.finish` over projects linked to the skill via `project_to_ideas`.
4. Sorted by category sort, then experience length desc.

### `/edu` — Education (`Feeds\Education` → `pages.edu`)
Same algorithm as Skills, rooted at topic `education` (82):
- Items = ideas in `University` (101), `Certificates` (113); topic `etc` (102) is excluded.
- Linked ideas in topic `education` (83, under pictures) → `pic`; linked ideas in `etc` → extra fields keyed by idea name.
- Dates from linked projects as for Skills.

### `/projects/{type}` — Project lists (`Feeds\Projects::getData`)
- `type=0` → `pages.team` (alias `/projectst`); `type≠0` → `pages.time` (alias `/projectsp`).
- Projects selected by having a linked idea in topic 28 named `team` or `individual`; ordered by `start` desc.
- For each project, its linked ideas (`project_to_ideas`) are classified:
  - topic 30 (`technology`) → `tech` / `tech_type` (also builds colour legend `techs`).
  - any linked idea that has children in topic 29 (`shorts`) → entry in `techs[]` = [short name, short description, idea description].
  - idea whose topic is a child of 22/23 (the project's own topic) → `details` = all ideas of that topic, `topics` = its sub-topics (`slides`, `job`) with their ideas. Ideas named `*_ideas` are expanded to their linked ideas.
  - idea whose topic is a child of 31 (`clients`) → `client`: ideas `name/link/location/industry` → `names`, others → `other`.

Example: project "Invento Labs" links skills (PHP@10, Laravel@10, MySQL@13…), `team`@28, `web`@30, `name`@41 (Pinga project topic), `name`@33 (client), plus index meta ideas (@127–157).

### `/project/{id}` — Project detail (`Feeds\Projects::getProject` → `pages.project`)
Same per-project shape as above for a single project (slides, job, client, techs).

### `/contact`, `/skill`, `/timeline`, `/team`, `/greet`, `/home`, `/appvue`, `/appjq`
Static Blade views; no DB reads. `/appvue` and `/appjq` are client-side elevator simulations and do not call `/api/*`. See [`endpoints.md`](endpoints.md) for full per-route detail.

### `/download/*.pdf`
Files from `public/docs`; logged by `logFileDownload` middleware.

## 3. JSON API (no in-repo consumer)

| Route | Source |
|---|---|
| `/api/projs/{type?}`, `/api/indi`, `/api/team` | `projects` + raw `ideas.topic` (filtered by topic 28 `team`/`individual`; not the Projects-feed shape) |
| `/api/v2/projs/{type?}` | child topics of config path `index → project` (`IndexService`) |
| `/api/proj/{id}`, `/api/proj/{id}/edit` | single project |
| `/api/topics`, `/api/topic/{topic}`, `/api/tech/{topic}` | `topics` tree with ideas |
| `/api/idea/{idea}` | single idea with links |
| GraphQL (`graphql/schema.graphql`) | Lighthouse over the same models |

## 4. Admin / authenticated pages

| Route | Data |
|---|---|
| `/dict/{tab}`, `/dict/{tab}/{id}`, `/dict/edit|create|store|substore|delete/...` | `DictController` + `Models/Repositories/*` (DictRepository, MultiLevelDictRepository): CRUD over `topics`/`ideas`/`languages`/`projects` with parent-child navigation. |
| `/edit/{tab}/{id}` | `RepDispatcher::dispatch` picks the repository by tab name. |
| `/topics` | Root topics with idea counts and descendant counts (`dashboard.topics`). |
| `/ideas` | All topics with descendants and ideas (`dashboard.topic_ideas`). |
| `/projs` | `ProjectController@index` project list. |
| `/topic/{id}` | One topic with parent. |
| `/main`, `/lang` | `features` CRUD demo, `languages` resource. |
| `/logs/{id}` (`/logq`, `/logd`) | Request/download log files (not DB). |

## 5. Adding content (cheat sheet)

- **New skill:** use `/admin/skills/create` (auth). Manually: insert `ideas` row in a topic under `technology` (1); optionally link an icon idea from topic 25 via `idea_to_idea(pidea_id=skill, cidea_id=icon)`; link to projects via `project_to_ideas` to get experience years.
- **New skill category:** add topic under 1 and an idea `name='sort', description=<order>` in it.
- **New project:** use `/admin/projects/create` (auth). Manually: insert `projects` (start/finish); create a topic under 22 or 23 with ideas (`name`, …) and sub-topics `slides`/`job`; link the project via `project_to_ideas` to: one idea of topic 28 (`team`/`individual`), one of topic 30 (tech), one idea in its own project topic, one idea in its client topic (under 31), and the skill ideas used.
- **Home page text/cards:** use `/admin/home` (auth), or edit `resources/data/home.json`; commit the file either way.
- **Translation/long text:** add `txts(idea_id, language_id=1, txt)`.
