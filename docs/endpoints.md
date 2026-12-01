# Endpoint Reference: Routes, Page Construction, and Data Sources

This document describes every HTTP endpoint in the application. For each one it covers what handles the request, how the response is built, and where the data comes from.
For the database layout (the topic/idea graph) and the record → page mapping, see [`page-data-map.md`](page-data-map.md). For data-quality findings, see [`data-audit.md`](data-audit.md).

Source of truth for the route table: `php artisan route:list`. Routes are declared in `routes/web.php`, `routes/api.php` (prefix `api`, middleware `api`) and `routes/auth.php` (Breeze). Packages register further routes.

---

## 1. Architecture at a glance

### 1.1 Data-source types

| Kind | Where | Used by |
|---|---|---|
| **JSON feed** (git-tracked) | `resources/data/home.json` (paragraphs of mini-markup + cards), read by `App\Services\HomeFeedService` through `App\Models\Feeds\Index` | `/`, `/admin/home*` |
| **Eloquent feeds** over the topic/idea graph | `App\Models\Feeds\{Skills, Education, Projects}` | `/skills`, `/edu`, `/projects/{type}`, `/project/{id}` |
| **Repositories** (dictionary CRUD) | `App\Models\Repositories\*`, chosen by `App\Components\RepDispatcher` | `/dict/*`, `/edit/*` |
| **Direct Eloquent in controllers** | `Topic`, `Idea`, `Project`, `Feature`, `Language` models | `/topics`, `/ideas`, `/projs`, `/topic/{id}`, `/main`, `/lang`, `/api/*` |
| **Lighthouse GraphQL** | `graphql/schema.graphql` → `Topic`/`Idea` models | `/graphql` |
| **Log files** | `storage/logs/connects.log`, `download.log`, written by middleware and read by `App\Services\FileService` | `/logs/{id}` |
| **Static files** | `public/docs/*.pdf` | `/download/*.pdf` |
| **None (static Blade / client-side JS)** | — | `/contact`, `/skill`, `/timeline`, `/team`, `/home`, `/test`, `/greet`, `/appvue`, `/appjq` |

All database access goes to MySQL (`DB_HOST=mycv.db`, db `mycv`).

### 1.2 Layouts

| Layout | Stack | Used by |
|---|---|---|
| `layouts/main-x.blade.php` | W3.CSS + Bootstrap 3 (CDN) + jQuery 3.2 + Font Awesome + AOS + `css/app_cv.css` | Public CV pages: `/`, `/skills`, `/edu`, `/projects/*`, `/project/*` |
| `layouts/main.blade.php` | Same stack without AOS; adds wow.js and Chart.js | `/contact`, `/skill`, `/timeline`, `/team`, `/home`, `/dict/*`, `/main`, legacy `form`/`list` |
| `<x-app-layout>` (`layouts/app.blade.php` + `layouts/navigation.blade.php`) | Breeze, Tailwind (`css/app.css`, `js/app.js`) | `/dashboard`, `/topics`, `/ideas`, `/logs/*`, `/topic/{id}` |
| `<x-lw-layout>` (`layouts/lw.blade.php` + `layouts/lwnav.blade.php`) | Breeze plus Livewire | `/projs` |
| `<x-guest-layout>` | Breeze | Auth pages |

The public sidebar in `main-x` uses fixed links: `/`, `/skills`, `route('edu')`, `/projects/0` (Team work), `/projects/1` (Personal work) and `/contact`.
The admin top navigation in `navigation.blade.php` links to `dashboard`, `topics`, `topic_ideas`, `projs`, `logq` and `logd`.

### 1.3 Middleware

| Alias | Class | Effect |
|---|---|---|
| `logRequest` | `App\Http\Middleware\LogRequestMiddleware` | Appends `date(+4h)\tpath\tip` to `storage/logs/connects.log`. |
| `logFileDownload` | `App\Http\Middleware\LogFileDownloadMiddleware` | Appends the same line format to `storage/logs/download.log`. |
| `auth` | Breeze session guard | Redirects to `/login`. |

Public registration (`/register`) is open, so any visitor can create an account and pass `auth`.

### 1.4 Service container bindings

`AppServiceProvider` binds `App\Models\Feeds\FeedInterface` to `App\Models\Feeds\Index`. This is how `MainController@home` receives the home feed.

---

## 2. Endpoint table

Legend: **MW** = middleware on top of `web`. **Log** = `logRequest`, **DL** = `logFileDownload`, **Auth** = `auth`.

### 2.1 Public CV site

| Method | URI | Name | MW | Handler | View | Data source |
|---|---|---|---|---|---|---|
| GET | `/` | `index` | Log | `MainController@home` | `pages.indexx` | `resources/data/home.json` via `Feeds\Index` → `Services\DataParser` |
| GET | `/skills` | `skills` | Log | `MainController@skills` | `pages.skills` | `Feeds\Skills` (topic tree `technology`) |
| GET | `/skills/{type}` | `skill` | — | `MainController@skills` | `pages.skills` | Same as `/skills`. `{type}` is ignored and the request is **not logged**. |
| GET | `/edu` | `edu` | Log | `MainController@edu` | `pages.edu` | `Feeds\Education` (topic tree `education`) |
| GET | `/projects/{type}` | `projects`¹ | Log | `MainController@projects` | `pages.team` (type 0) / `pages.time` (otherwise) | `Feeds\Projects::getData` |
| GET | `/project/{id}` | `projects`¹ | Log | `MainController@project` | `pages.project` | `Feeds\Projects::getProject` |
| ANY | `/projectst` | `projectst` | Log | Redirect → `/projects/0` | — | — |
| ANY | `/projectsp` | `projectsp` | Log | Redirect → `/projects/1` | — | — |
| GET | `/contact` | — | Log | Closure | `contact` | Static HTML |
| GET | `/skill` | — | Log | Closure | `skills-accordion` | Static HTML (an earlier hand-written skills page) |
| GET | `/download/cv_eng_g.pdf` | — | DL | Closure | file response | `public/docs/cv_eng_g.pdf` |
| GET | `/download/cv_eng_short.pdf` | — | DL | Closure | file response | `public/docs/cv_eng_short.pdf` |
| GET | `/download/cv_long_ru.pdf` | — | DL | Closure | file response | `public/docs/cv_long_ru.pdf` |
| GET | `/download/cv_ru.pdf` | — | DL | Closure | file response | `public/docs/cv_ru.pdf` |

¹ The name `projects` is registered twice. The later registration wins, so `route('projects', …)` resolves to `/project/{id}`. Nothing calls it by name; the sidebar uses literal URLs.

### 2.2 Static and demo pages (not logged, no data)

| URI | Name | View | Notes |
|---|---|---|---|
| `/test` | — | `adminlte` | AdminLTE demo |
| `/timeline` | `timeline` | `timeline` | Static timeline mock-up |
| `/team` | `team` | `team` | Static mock-up. Not the same page as `/projects/0`. |
| `/home` | — | `index` | Old static home page (`layouts.main`, with `inc/modals_index`) |
| `/greet` | — | `greet` | Includes `inc.parse` and runs a hard-coded `$sample` string through an in-view PHP markup parser (prototype of `DataParser`). |
| `/appvue` | — | `app.vue` | Vue 3 shell (`mix('js/vue.js')` → `components/App.vue`). Elevator simulation; no backend calls. |
| `/appjq` | — | `app.jq` | jQuery elevator simulation (`public/js/jq.js`); no backend calls. |

### 2.3 Authenticated admin (Breeze)

| Method | URI | Name | Handler | View | Data source |
|---|---|---|---|---|---|
| GET | `/dashboard` | `dashboard` | Closure | `dashboard` (+ `inc.aboutproj`) | Static text ("how to add a project") |
| GET | `/projs` | `projs` | `ProjectController@index` | `lw.projs` + `@livewire('project')` | `Project::with('ideas')` |
| GET | `/logs/{id}` | `logs` | `FileController@showLog` | `dashboard.log` | `FileService`: `connects.log` (0) / `download.log` (1) |
| ANY | `/logq`, `/logd` | `logq`, `logd` | Redirect → `/logs/0`, `/logs/1` | — | — |
| GET | `/dict/{tab}` | `dict.uix` | `DictController@index` | `dict.list` | `Repository::getList()` |
| GET | `/dict/{tab}/{id}` | `dict.six` | `DictController@subindex` | `dict.list` | `Repository::getSubList($id)` + `getPath($id)` |
| GET | `/dict/edit/{tab}/{id}` | `dict.edit`² | `DictController@form` | `dict.form` | `Repository::getForm($id)` |
| GET | `/dict/create/{tab}/{id}` | `dict.create` | `DictController@subform` | `dict.form` | `MultiLevel Repository::getSubForm($id)` |
| POST | `/dict/store/{tab}/{id}` | `dict.store` | `DictController@store` | Redirect → `dict.uix` | Repository save |
| POST | `/dict/substore/{tab}/{id}/{parent}` | `dict.substore` | `DictController@substore` | Redirect → `dict.six` | Repository save under parent |
| GET | `/dict/delete/{tab}/{id}` | `dict.delete`² | `DictController@destroy` | Redirect | Repository delete (**GET deletes data**) |
| GET | `/dict/test/{tab}` | — | `DictController@test` | `var_dump` | Debug |
| GET | `/admin/skills` | `admin.skills.index` | `Admin\SkillController@index` | `admin.skills.index` | `SkillService::categories()` + `skills()` |
| GET | `/admin/skills/create` | `admin.skills.create` | `Admin\SkillController@create` | `admin.skills.form` | Categories, `Project` list, `public/images/symbols/*` |
| POST | `/admin/skills` | `admin.skills.store` | `Admin\SkillController@store` (`SkillRequest`) | Redirect → index | `SkillService::save()` |
| GET | `/admin/skills/{skill}/edit` | `admin.skills.edit` | `Admin\SkillController@edit` | `admin.skills.form` | Skill + its text, icon, badge, projects |
| PUT/PATCH | `/admin/skills/{skill}` | `admin.skills.update` | `Admin\SkillController@update` (`SkillRequest`) | Redirect → index | `SkillService::save()` |
| DELETE | `/admin/skills/{skill}` | `admin.skills.destroy` | `Admin\SkillController@destroy` | Redirect | `SkillService::delete()`; refused while other ideas link to the skill |
| GET | `/admin/projects` | `admin.projects.index` | `Admin\ProjectController@index` | `admin.projects.index` | `ProjectService::summaries()` |
| GET | `/admin/projects/create` | `admin.projects.create` | `Admin\ProjectController@create` | `admin.projects.form` | Employment/tech types, clients, skills with badges, task features, `public/images/projects/*` |
| POST | `/admin/projects` | `admin.projects.store` | `Admin\ProjectController@store` (`ProjectRequest`) | Redirect → index | `ProjectService::save()` |
| GET | `/admin/projects/{project}/edit` | `admin.projects.edit` | `Admin\ProjectController@edit` | `admin.projects.form` | `ProjectService::values()` |
| PUT/PATCH | `/admin/projects/{project}` | `admin.projects.update` | `Admin\ProjectController@update` (`ProjectRequest`) | Redirect → index | `ProjectService::save()` |
| DELETE | `/admin/projects/{project}` | `admin.projects.destroy` | `Admin\ProjectController@destroy` | Redirect → index | `ProjectService::delete()` |
| GET | `/admin/home` | `admin.home.index` | `Admin\HomeController@index` | `admin.home.index` | `HomeFeedService` (paragraphs, cards, usage) |
| GET | `/admin/home/paragraphs/create` | `admin.home.paragraphs.create` | `Admin\HomeParagraphController@create` | `admin.home.paragraph-form` | Card names, parameterless GET routes |
| POST | `/admin/home/paragraphs` | `admin.home.paragraphs.store` | `Admin\HomeParagraphController@store` (`HomeParagraphRequest`) | Redirect → index (or the form again with `preview`) | `HomeFeedService::saveParagraph()` (appends) |
| GET | `/admin/home/paragraphs/{n}/edit` | `admin.home.paragraphs.edit` | `Admin\HomeParagraphController@edit` | `admin.home.paragraph-form` | Paragraph `n` (1-based) |
| PUT/PATCH | `/admin/home/paragraphs/{n}` | `admin.home.paragraphs.update` | `Admin\HomeParagraphController@update` (`HomeParagraphRequest`) | Redirect → index | `HomeFeedService::saveParagraph()` |
| DELETE | `/admin/home/paragraphs/{n}` | `admin.home.paragraphs.destroy` | `Admin\HomeParagraphController@destroy` | Redirect → index | `HomeFeedService::deleteParagraph()` |
| POST | `/admin/home/paragraphs/{n}/move` | `admin.home.paragraphs.move` | `Admin\HomeParagraphController@move` (`direction=up|down`) | Redirect → index | `HomeFeedService::moveParagraph()` |
| GET | `/admin/home/cards/create` | `admin.home.cards.create` | `Admin\HomeCardController@create` | `admin.home.card-form` | w3 colour list |
| POST | `/admin/home/cards` | `admin.home.cards.store` | `Admin\HomeCardController@store` (`HomeCardRequest`) | Redirect → index (or the form again with `preview`) | `HomeFeedService::saveCard()` (appends) |
| GET | `/admin/home/cards/{card}/edit` | `admin.home.cards.edit` | `Admin\HomeCardController@edit` | `admin.home.card-form` | Card by name + paragraphs using it |
| PUT/PATCH | `/admin/home/cards/{card}` | `admin.home.cards.update` | `Admin\HomeCardController@update` (`HomeCardRequest`) | Redirect → index | `HomeFeedService::saveCard()`; a rename rewrites `<old>`/`[old]` in paragraphs |
| DELETE | `/admin/home/cards/{card}` | `admin.home.cards.destroy` | `Admin\HomeCardController@destroy` | Redirect | `HomeFeedService::deleteCard()`; refused while a paragraph uses the card |

² `dict.edit` and `dict.delete` are also registered by the unauthenticated `/edit/{tab}/{id}` and `/delete/{tab}/{id}`. The `/dict/...` versions are registered later and win, so the links in `dict.list` resolve correctly.

### 2.4 Unauthenticated admin and legacy routes

None of these routes require login.

| Method | URI | Name | Handler | View | Data / status |
|---|---|---|---|---|---|
| GET | `/topics` | `topics` | `TopicController@topics` | `dashboard.topics` | Root topics with `descend_counts` (recursive) and `ideas_count` |
| GET | `/ideas` | `topic_ideas` | `TopicController@topic_ideas` | `dashboard.topic_ideas` | All topics (not just roots) with `descendants` and `ideas` |
| GET | `/topic/{id}` | — | `MainController@topic` | `topic` | `Topic` with `parent:id,name`; JSON is passed to `<toptab-component>` (`mix('js/app_vue.js')`) |
| GET | `/edit/{tab}/{id}` | `dict.edit` | `MainController@edit` | `form` | **Broken**: passes a repository object to a view that expects an array |
| GET | `/edit/{tab}` | — | `MainController@edit` | — | **Broken**: `$id` is required |
| GET | `/delete/{tab}/{id}` | `dict.delete` | `MainController@form` | `edit` | **Broken**: view `edit` does not exist |
| POST | `/edit/features` | — | `MainController@features` | `req` | Echoes a validated `FeatureRequest` |
| GET | `/main` | `main.index` | `MainController@index` | `list` | `Feature::all()` |
| POST | `/main` | `main.store` | `MainController@store` | Redirect | Creates a `Feature`; sets `$feature->feature` but the column is `name` (bug) |
| resource | `/lang[/…]` | `lang.*` | `LanguageController` | — | `index` = `dd()` dump; `create` (GET) **inserts** a hard-coded language; `store` updates by request `id`; the rest are empty |

### 2.5 JSON API

Routes in the `web.php` group `prefix('api')->name('api.')` use only the `web` middleware: no auth and no throttle.

| URI | Name | Handler | Response |
|---|---|---|---|
| `/api/projs/{type?}` | `api.api-projs` | `api\ProjectController@index` | Up to 40 projects with `ideas.topic`, ordered by `start` desc. `type=1` → has idea `team` in topic 28; any other non-null value → `individual` |
| `/api/indi` | `api.api-projs-indi` | `@indi` | Projects linked to idea `individual` (topic 28) |
| `/api/team` | `api.api-projs-team` | `@team` | Projects linked to idea `team` (topic 28) |
| `/api/proj/{id}` | `api.api-proj`³ | `@proj` | Project with `ideas.topic.topic` |
| `/api/proj/{id}/edit` | `api.api-proj`³ | `@projEdit` | Project fields plus `dics` = `IdeaRepository::getDropdown('employment_type')` (config `sys.proj.employment_type`) |
| `/api/topics` | `api.topics` | `api\TopicController@topics` | Root topics with `descend_counts`, `ideas`, `ideas_count` |
| `/api/topic/{topic}` | `api.topic` | `@show` | Route-model-bound topic with `descendants`, `ideas` |
| `/api/tech/{topic}` | `api.idea`³ | `@tech` | Topic with `descend_ideas`, `ideas` |
| `/api/idea/{idea}` | `api.idea`³ | `api\IdeaController@show` | Idea with `ideas.topic`, `topic` |
| `/api/v2/projs/{type?}` | `api.v2api2-projs` | `api\V2\ProjectController@index` | `IndexService::getTopics('proj_index')`: child topics of the path `index → project` (config `sys.proj.proj_index`). The rest of the method is unreachable. |

³ The names `api.api-proj` and `api.idea` are each registered twice; the later route wins.

**No consumer in this repository calls these endpoints.** `LeadComponent.vue` fetches `/topic-api`, a route that does not exist. `SamComponent.vue` fetches `jsonplaceholder.typicode.com`. They may serve an external front end.

Routes in `routes/api.php` use the `api` middleware (throttle, stateless):

| URI | Handler | Response |
|---|---|---|
| `GET /api/user` | Closure (`auth:sanctum`) | The current user |
| resource `/api/topics-data` | `TopicController` (the **web** controller) | `index` = all topics with `topic_name` as JSON. `create` (GET) **inserts a dummy topic**. The other methods are empty. |

### 2.6 GraphQL and docs (packages)

| URI | Source |
|---|---|
| `GET/POST /graphql` | Lighthouse, `graphql/schema.graphql`. Query `topics` (`@paginate`, no `max_count`) and `topic(id)` (`@find`). Mutations `createTopic` and `createIdea` (`@create`) have **no auth guard**. |
| `/graphql-playground` | Interactive IDE, publicly accessible |
| `/api/documentation`, `/docs` | l5-swagger. No `@OA` annotations exist in `app/`, so the spec is empty or stale. |

### 2.7 Auth (Breeze, `routes/auth.php`)

| Routes | Notes |
|---|---|
| `register`, `login`, `forgot-password`, `reset-password/{token}` | Guest-only (`RedirectIfAuthenticated`). After login or registration the user is redirected to `RouteServiceProvider::HOME = /dashboard`. |
| `verify-email*`, `confirm-password`, `logout` | `auth` |

The `GET /login` closure in `web.php` (view `test`) is shadowed by the Breeze login route.

---

## 3. Page construction in detail

### 3.1 `/`: Home (JSON feed + mini-markup)

```
MainController@home(FeedInterface $feed)          // Feeds\Index via container
  └─ (new Services\DataParser($feed))->handle()   // returns [paragraphs, dialogs]
       ├─ $feed->getText()  → HomeFeedService::paragraphs(): 16 paragraphs of mini-markup
       └─ $feed->getData()  → HomeFeedService::cards(): ~30 cards keyed exp.* / economy.* / projects.* / tasks.*
           each: name, color, text, dialog{title, content: [[heading, ...items], …]}
           (both read from resources/data/home.json)
  └─ view pages.indexx (layout main-x)
       ├─ @foreach paragraph → pages.paragraph → pages.button | pages.list | <a> | badge
       └─ @include pages.popups2 → one hidden pages.popup per dialog
```

The mini-markup tokens, parsed by `App\Services\DataParser`:

| Token | Renders as |
|---|---|
| `<key text>` | Coloured button. Its `onclick="openDialog('key')"` copies `#key-content` into the shared modal and applies the card colour. |
| `<@text>` | Badge |
| `<a.routeName text>` | `<a href="{{ route(routeName) }}">`. The only one in use is `projectsp`. |
| `<i [[…]][[…]]>` | Bullet list; `[key]` buttons are allowed inside list items |

No database is used. The content lives in `resources/data/home.json`, which is under git. Edit it at `/admin/home` (see §3.7) or by hand, and commit the file — edits made on a server change the working tree there.
A card's popup shows two columns (`w3-half`) only when it has exactly two; otherwise only the first column is shown. Card names must not start with `a` or `i`, because the parser would read them as a link or a list.
`App\Components\DataParser` is an older and **unused** copy of the parser.

### 3.2 `/skills`: Skills accordion

`Feeds\Skills::getData()`:

1. Find the root topic `name='technology' AND topic_id IS NULL`, then collect all descendant topic ids with `TopicRepository::getSubIds` (recursive).
2. Load ideas in those topics, excluding ideas named `sort`, with:
   - the parent topic as `c_id`, `c_name`, `c_desc`;
   - a sub-select `sort` = the `description` of the sibling idea named `sort` in the same topic;
   - `text` (`txts` where `language_id = 1`), which overrides `description`;
   - linked ideas (`idea_to_idea`). A linked idea whose topic is named `technologies` supplies `pic`: a Font Awesome class, or a filename under `images/symbols/`.
3. For each skill, take the minimum `start` and maximum `finish` over the projects linked through `project_to_ideas`. `DateFormat` turns these into `start` (year) and `length` (years).
4. Sort by `sort` ascending, then `length` descending.

The view `pages.skills` groups items by category (`c_desc` is the accordion header) and renders `description` **unescaped** (`{!! !!}`), so the database stores trusted HTML.

### 3.3 `/edu`: Education

`Feeds\Education` uses the same algorithm with root topic `education`, with these differences:

- Ideas in the sub-topic `etc` are excluded from the list.
- A linked idea in topic `etc` adds an extra key/value pair to its item (key = the idea name).
- The picture topic is `education` (under `pictures`), not `technologies`.

The view `pages.edu` reads `$item['finish']`, but the feed only sets `start` and `length`.

### 3.4 `/projects/{type}`: Project timelines

`MainController@projects($type)`:

- `type == 0` → `Projects::TEAM` → view `pages.team`
- any other value → `Projects::INDI` → view `pages.time`
- `type == 100` → `dd()`, a debug dump

`Feeds\Projects` relies on these hard-coded topic ids:

| Constant | Topic id | Role |
|---|---|---|
| `TYPE` | 28 (`proj_emp_type`) | Selects projects that have an idea named `team` / `individual` |
| `TECH` | 30 (`technology`) | Idea name → `tech`; description → `tech_type`; also builds the colour legend `techs` |
| `SHORTS` | 29 (`shorts`) | Linked ideas that have children here become short tech badges |
| `DETAILS` | 21 (`projects`) | An idea whose topic is a grandchild of 21 (the project's own topic) → `details` + sub-topics (`slides`, `job`) as `topics` |
| `CLIENTS` | 31 (`clients`) | An idea in a child topic → `client.names` (`name`/`link`/`location`/`industry`) or `client.other` |
| `INDUSTRIES` | 38 | Unused |

Construction of the page:

```
Projects::getData($type)
  Project::whereHas(ideas: topic 28, name = team|individual)->orderBy(start desc)->with(ideas.topic)
  foreach project → formatData():
      id, name, start/finish (DateFormat: int months since 1990 → "Mon YYYY")
      tech, tech_type, techs[], details[], topics[], client{names, other}
      ideas named "*_ideas" are expanded to their linked ideas
      setColor(): cycles the palette (resets after 4 → only 4 colours are used)
view pages.time | pages.team (layout main-x)
  ├─ pages.proj  → timeline cards: proj_time, proj_detail, proj_client, proj_line, proj_techs
  └─ pages.proj_popups → one modal per project: pages.proj_popup
        ├─ proj_ideas (job/description lists)
        └─ proj_slider3 (topic "slides": /images/projects/{topic.description}/{idea.name})
```

`formatData` issues several queries per project (N+1 pattern).

### 3.5 `/project/{id}`: Single project

`Projects::getProject($id)` builds the same shape as above for one project. `pages.project` renders `pages.proj_popup` and opens it automatically from JavaScript on load. Deep links therefore show the project modal.

### 3.6 Admin dictionaries: `/dict/*`

```
DictController → RepDispatcher::dispatch($tab)      // flat: lang, feat, idea, topic, proj
              → RepDispatcher::mlDispatch($tab)     // multi-level: topic, idea
Repository::columns()  → [{name, label, validation, length, type: text|hidden|datestamp}]
          getList / getSubList / getForm / getSubForm / getPath / save / delete
view dict.list (layout main): Rtable grid; column widths = length×10 % (lengths sum to 9)
     + edit / delete / create links (dict.edit, dict.delete, dict.create)
     + breadcrumb (inc.breadcrumb) from TopicRepository::getPath
     + for tab "proj": inc.aboutproj cheat-sheet
view dict.form: one input per column; datestamp → inc.datefield (month/year selects)
     action → dict.store or dict.substore (when is_mult)
```

An unknown `{tab}` triggers an "undefined array key" error, not the intended "No such dictionary" exception.

### 3.7 Dashboard views

| Page | Construction |
|---|---|
| `/topics` | Recursive `dashboard.partials` tree with `id.name : ideas_count`; a JavaScript caret toggles nested `<ul>` elements |
| `/ideas` | Same tree, with the ideas listed under each topic |
| `/projs` | Treeview of projects, each with a name/description table of its linked ideas. The Livewire `Project` component only renders a heading. |
| `/logs/{id}` | `FileService` reads the whole log file, reverses it and paginates it with `LengthAwarePaginator` (50 per page). Lines containing `getMyIP()` (hard-coded `92.51.75.166`) are highlighted. |
| `/admin/skills` | One table per skill category (topic tree under `technology`, labelled "parent / child"), listing each skill's icon, name, long text or description, badge, project count and earliest project start. `sort` ideas are excluded. |
| `/admin/skills/create`, `/admin/skills/{skill}/edit` | One form that writes a complete skill entry in a single transaction (`SkillService::save`): the `ideas` row (name, category, description); the English `txts` row (an empty value deletes it); the icon idea in topic `technologies`, linked as `symbol` (an FA class or a file in `images/symbols`); the badge idea in topic `shorts`, linked as `short` (label + order, used on project cards); and the `project_to_ideas` links, which drive the experience dates on `/skills`. `{skill}` returns 404 unless the idea is a skill. |
| `/admin/projects` | Every project, newest start first: name (links to `/project/{id}`), card title, period, employment type, tech type, client and number of linked skills. |
| `/admin/home` | The home page as editable parts: every paragraph rendered as on `/` (card buttons link to their card's editor), its markup in a `<details>`, and ↑/↓/Edit/Delete; then a table of cards (button, name, popup title, column count, paragraphs using it). A markup legend closes the page. |
| `/admin/home/paragraphs/*` | A textarea for the mini-markup with helper buttons that insert a badge, a card button, a route link or a bullet list (inside `<i …>` they insert the `[ ]` form). **Preview** renders through the real `DataParser` without saving. `HomeFeedService::paragraphErrors()` rejects anything that would break or garble `/`: unknown cards or routes, routes with parameters, stray or unclosed `<>`/`[]`, empty tokens, lists without items, text dropped outside `[[ ]]`, nested lists. |
| `/admin/home/cards/*` | Name, w3 colour (with swatch), button label (text and `<@badges>` only), popup title, and two columns of heading + one item per line. Preview shows the button and popup. Writes go to the JSON file under an exclusive lock. |
| `/admin/projects/create`, `/admin/projects/{project}/edit` | One form that writes a complete project entry in a single transaction (`ProjectService::save`): the `projects` row (name; start/finish as `YYYY-MM`, stored as month stamps); `project_to_ideas` links to one employment idea (topic 28 — it also puts the details topic under 22 `individual` or 23 `team`), one tech idea (topic 30), the skills (at least one must have a badge, otherwise `Feeds\Projects` fails) and the client (an existing topic under 31, or a new one with name + location); the project's own details topic with the ideas `name` (title), `type` (headline), `position`, `link` (empty = deleted), `tasks_ideas` (heading, linked as `jobs` to feature ideas under `features`; new task lines are created in the features topic named like the tech type), and the subtopics `job` and `slides` (`name: description` lines, upserted in order; no lines = subtopic deleted). Links to any other ideas (e.g. the `index` tree) are preserved. Delete removes the links and the details topic tree (if no other project uses it); clients and tasks stay. |
| `/topic/{id}` | Topic JSON passed as a prop to the Vue `toptab-component` (`js/app_vue.js`). This bundle is **not** in `mix-manifest.json`, so the page fails unless it is built. |

---

## 4. Known defects and risks

| # | Area | Issue |
|---|---|---|
| 1 | Security | Open `/register` gives any visitor access to `/dashboard`, `/dict/*` (CRUD) and `/logs/*` (visitor IPs). |
| 2 | Security | Unauthenticated write endpoints: `POST /main`, `/lang` (`GET /lang/create` inserts), `GET /api/topics-data/create` (inserts), the GraphQL `createTopic`/`createIdea` mutations, and the public `/graphql-playground`. |
| 3 | Security | `/topics`, `/ideas`, `/topic/{id}` and all `/api/*` routes expose the whole topic/idea graph without auth. |
| 4 | Security | `public/docs/` is web-served, so `/docs/*.doc(x)` drafts (for example `cv_ru_edit_01.docx`) can be downloaded directly, bypassing `logFileDownload`. |
| 5 | HTTP semantics | `GET /dict/delete/...` deletes data, and `GET` create routes insert data, so prefetchers and crawlers can mutate the database. |
| 6 | Routing | Duplicate route names: `projects`, `dict.edit`, `dict.delete`, `api.api-proj`, `api.idea`. |
| 7 | Broken routes | `/edit/{tab}`, `/edit/{tab}/{id}`, `/delete/{tab}/{id}`, `/lang` (`dd`), `/projects/100` (`dd`), `/dict/test/*` (`var_dump`). |
| 8 | Data | `MainController@store` writes `feature` instead of `name`. `pages.edu` reads the unset `finish`. `Feeds\Skills` assigns an array to `$id` through `?? $arr[0]['id']`. |
| 9 | Coupling | Projects feed depends on fixed topic ids (21/28/29/30/31). Renumbering breaks the pages; see `data-audit.md`. |
| 10 | Performance | N+1 queries in `Feeds\Projects::formatData`. Skills/Education compute dates per idea with extra queries. |
| 11 | Logging | `/skills/{type}` and the static pages are not logged. Log timestamps are shifted by a hard-coded +4h. |
| 12 | Front end | `LeadComponent.vue` calls the non-existent `/topic-api`. Mixed Mix (`mix()`) and Vite configs; `js/app_vue.js` is not built. |
| 13 | Docs | The Swagger UI is published, but there are no annotations. |
