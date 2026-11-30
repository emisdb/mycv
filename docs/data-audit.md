# Data Consistency Audit (adversarial)

Snapshot: live DB `mycv`, 2026-11-30. Companion to `page-data-map.md`.
All findings are reproducible with `bin/db.sh`; queries are in §5.

## 1. What is healthy

| Check | Result |
|---|---|
| Topics with missing parent | 0 |
| Ideas with missing topic, dangling links in `idea_to_idea` / `project_to_ideas` | 0 (FKs exist for these 5 relations) |
| Projects with `start > finish` or zero dates | 0 |
| Projects without employment type (topic 28) / tech type (topic 30) / detail topic (22/23) | 0 |
| Project's `team/individual` idea contradicts its 22/23 branch | 0 |
| Skill categories without a `sort` idea; skills not linked to any project; icons not used | 0 |

The public pages render correctly today. The problems below are about **fragility, ambiguity and hidden duplication**, not current breakage.

## 2. Findings

### Critical: structure is implicit and enforced only by code
1. **Meaning is encoded in magic topic IDs.** `Feeds\Projects` hard-codes 21, 28, 29, 30, 31. Skills/Education find roots by *name* (`technology`, `education`). Re-importing, reseeding or renumbering silently breaks pages. Nothing in the DB marks a topic as a "system" topic.
2. **Same name, different meaning.** `technology` exists as root (1, skills) and as 30 (project tech type). `education` exists as 82 (content) and 83 (pictures). `slides`/`job` exist under ~20 different parents. Name lookups that forget `whereNull('topic_id')` would pick the wrong one.
3. **No schema-level cardinality.** "A project has exactly one emp type, one tech type, one client, one detail topic" is held only by convention. `Projects::formatData` keeps the *last* matching idea, so a second link would silently override the first.
4. **Polymorphic `ideas.description`.** It holds prose, HTML (`<ul>…`), Font Awesome classes (`fa fab fa-php`), image filenames (`yii.png`), sort numbers, and dates. There is no type, so there is no validation. 76 ideas have `description = name` (placeholder content).

### High: duplication and redundant meta-models
5. **Three parallel definitions of the project schema.** Topic 28 (`proj_emp_type`) is used by code. Branches `120 index → 121 dic / 126 project` and `138 structure → 139 client / 144 project` describe the same fields again (`proj_emp_type` appears as topics 28, 123, 152 and field 154). Topic 133 holds 33 identical ideas `proj_emp_type:value`, and 157 holds 31 identical `ix_project`. These are per-project marker rows: 5–9 extra links per project in `project_to_ideas` that no page reads.
6. **Duplicate rows.**
   - `project_to_ideas`: 1 duplicated (project, idea) pair.
   - `idea_to_idea`: 10 duplicated (parent, child) pairs.
   - Duplicate idea names in the same topic: 10 groups. Examples: `start`×4 and `finish`×4 in `etc` (102), `name`×23 in `project_client` (130), `role`×2–3 in several `job` topics, `Leadspedia`×2 in `shorts` (29).
   - Duplicate sibling topics: `job` ×3 under parent 159.
   
   Neither join table has a UNIQUE key.
7. **Education key/value is ambiguous.** `etc` holds bare `start`/`finish` ideas that belong to an item only through `idea_to_idea`. These are attributes modelled as rows, with no owner column.
8. **Project dates live in two worlds.** `projects.start/finish` are integer month counters (e.g. 93 ≈ 2007-10), not dates. Skill and education periods are derived from them. Education items with no linked project get no dates.

### Medium: hygiene
9. **31 empty leaf topics** (no ideas, no children). Examples: `vacancy`, `hasMany`, `belongsTo`, `proposal *`, `slides` (108), `job` (182, 163, 166, 168), `project_slides`, `tech`.
10. **233 ideas are never linked** in either join table. Most are expected, because pages read slides and job ideas by topic. The rest are notes (`phrase`, `laravel`, `bookmarks` roots), which mixes personal notes with CV content in one tree.
11. **Missing data:**
    - 1 project has no client.
    - 2 project topics (under 22/23) are linked to no project.
    - 7 skills have no icon: MS Access, gcc/qcc, HasOffers, Facebook Ads, Everflow, Post Affiliate Pro, Vite.
12. **Missing FKs:** `topics.topic_id` (self), `txts.idea_id`, `txts.language_id`, `sketches.*`. `txts` has no UNIQUE(`idea_id`,`language_id`), so `Idea::text()` (hasOne) is nondeterministic if a duplicate appears.
13. **Typos/inconsistent casing:** `emded` (idea 83), `Various small project`, mixed case in topic names (`backend` vs `Project Management`).
14. **Dead tables:** `publishes`, `sketches` (0 rows), `features` (demo).

### Code-side defects that mask data problems
- `Education/Skills::getData`: `$id = ($arr = …->toArray()) ?? $arr[0]['id'];` always yields the *array*, never the id. It works only because `getSubIds` tolerates it.
- `Projects::formatData` runs a query per linked idea (N+1, ~20 queries per project). `usort` returns bool (deprecated in PHP 8).

## 3. Recommendations

Ordered by value/effort. Items A–C are safe and non-breaking.

**A. Lock what already exists (no code change):**
1. Delete the duplicate join rows, then add `UNIQUE(project_id, idea_id)` and `UNIQUE(pidea_id, cidea_id)`.
2. Add the missing FKs: `topics.topic_id → topics.id`, and `txts.idea_id`/`language_id`, plus `UNIQUE(idea_id, language_id)` on `txts`.
3. Add `UNIQUE(topic_id, name)` on `topics`, after merging the three `job` topics under 159.

**B. Make system topics explicit.**
- Add a column `topics.code VARCHAR(32) UNIQUE NULL`, e.g. `skills_root`, `proj_emp_type`, `proj_tech`, `shorts`, `clients`, `projects_root`, `pictures_tech`, `edu_root`.
- Replace hard-coded IDs and name lookups in the feeds with `Topic::code('proj_tech')`. This removes the risk of collisions between topics that share a name (findings 1–2).

**C. Clean up:**
- Remove the 31 empty leaf topics and the unused project topics, or attach them to a project.
- Fix the typos.
- Fill in the 7 missing skill icons and the missing client.
- Move the `phrase`/`laravel`/`bookmarks` notes to a separate root `notes`, or to another DB.

**D. Remove the redundant meta-model.**
- Decide on one source for the project field definitions. Recommendation: drop `120 index` and `138 structure`, after confirming the admin/API code does not need them (grep for 126–157).
- Delete the per-project marker ideas in 133 and 157 and their `project_to_ideas` links.

**E. Promote fixed attributes to columns.** This is the core fix. Use the graph only for genuinely open-ended data.

| Now (graph) | Proposed |
|---|---|
| project ↔ idea in topic 28 (`team`/`individual`) | `projects.emp_type ENUM('team','individual')` |
| project ↔ idea in topic 30 | `projects.tech_type_id → ideas.id` (or small `tech_types` table) |
| project ↔ idea in a client topic under 31 | `clients` table (`name, link, location, industry`) + `projects.client_id` |
| project ↔ idea in its own topic under 22/23 | `projects.topic_id → topics.id` (detail root: slides, job) |
| skill icon via `idea_to_idea` to topic 25 | `ideas.icon VARCHAR` (or keep link but add `link_type`) |
| category order via idea named `sort` | `topics.sort INT` |
| education `start`/`finish` ideas in `etc` | `ideas.start/finish` or an `idea_attributes(idea_id, key, value)` table |
| `projects.start/finish` month counters | `DATE` columns (keep accessor in `DateFormat`) |

With E in place, `project_to_ideas` keeps one meaning: "skills used on the project". That makes the experience-years calculation correct by construction.

**F. Typed links.** If `idea_to_idea` stays generic, add `type ENUM('icon','short','picture','attr','child')`, so code filters by link type instead of by the linked idea's topic name.

**G. Guardrails.**
- Add an artisan command `data:audit` that runs the §5 queries and fails on non-zero results.
- Run it in CI or before a dump. Feature tests for `/skills`, `/edu` and `/projects/{0,1}` against a seeded DB catch regressions from data moves.

Suggested sequence: A → C → B → D → E (one attribute per migration, feed updated in the same PR) → G.

## 4. Risk notes
- E changes what the feeds read. Each step needs a data migration plus a feed change, and a before/after check of the page output (e.g. snapshot JSON from `/api/projs/0`, `/api/projs/1`).
- Take a `mysqldump` before A–D. All deletes are irreversible.

## 5. Audit queries (excerpt)

```sql
-- duplicate join rows
SELECT project_id, idea_id, COUNT(*) FROM project_to_ideas GROUP BY 1,2 HAVING COUNT(*)>1;
SELECT pidea_id, cidea_id, COUNT(*) FROM idea_to_idea GROUP BY 1,2 HAVING COUNT(*)>1;
-- duplicate names
SELECT topic_id, name, COUNT(*) FROM ideas  GROUP BY 1,2 HAVING COUNT(*)>1;
SELECT topic_id, name, COUNT(*) FROM topics GROUP BY 1,2 HAVING COUNT(*)>1;
-- empty leaf topics
SELECT t.id, t.name, t.topic_id FROM topics t
WHERE NOT EXISTS (SELECT 1 FROM ideas i WHERE i.topic_id=t.id)
  AND NOT EXISTS (SELECT 1 FROM topics c WHERE c.topic_id=t.id);
-- projects without client
SELECT p.id, p.name FROM projects p WHERE NOT EXISTS (
  SELECT 1 FROM project_to_ideas x JOIN ideas i ON i.id=x.idea_id
  JOIN topics t ON t.id=i.topic_id WHERE x.project_id=p.id AND t.topic_id=31);
-- skills without icon
SELECT i.id, i.name FROM ideas i JOIN topics t ON t.id=i.topic_id
WHERE t.topic_id=1 AND i.name<>'sort' AND NOT EXISTS (
  SELECT 1 FROM idea_to_idea x JOIN ideas c ON c.id=x.cidea_id
  WHERE x.pidea_id=i.id AND c.topic_id=25);
```
