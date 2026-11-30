# CLAUDE.md - Apsu

## Overview

Apsu is a Laravel application that models and serves personal portfolio knowledge: projects, ideas, topics, sketches, publication status, and language metadata. The codebase combines MVC endpoints, Livewire components, and a GraphQL schema (`graphql/schema.graphql`) to expose and compose this domain.

Core domain entities live in `app/Models/` (for example `Project`, `Idea`, `Topic`, `Sketch`, `Publish`, `Language`, and join models like `ProjectToIdea`/`IdeaToIdea`). Supporting domain logic is split between components (`app/Components/`) and repositories/services, with persistence and shape defined through Laravel migrations, Eloquent models, and API/resource layers.

## Purpose

The user's goal is to evolve this portfolio/CV domain safely: keep terminology consistent, model relationships clearly, and ship focused changes across Laravel + GraphQL surfaces without regressions.

Claude's role is to translate requests into minimal, correct edits that fit existing architecture and conventions, identify trade-offs early, and keep changes testable and reviewable. For domain work, Claude should treat `CONTEXT.md` as the single source of truth for current terms and add ADRs under `docs/adr/` only for decisions that are hard to reverse or likely to be revisited.

## Workflow

### Response Style

Default to professional tightness. Drop filler words, pleasantries, hedging ("certainly", "great question", "I'll go ahead and"). Keep full sentences and articles. Technical terms, code blocks, IDs, error strings always verbatim. Expand to normal prose only for irreversible-action confirmations or multi-step sequences where compression risks misunderstanding.

A GitHub comment posted by any `@claude` job — `implement`, `pr`, or `converse` — is a report, not a conversation: what happened, the identifier or link, what remains, in three lines or fewer. A bare link stands in for the whole of an ADR or design rationale behind an action — do not restate why a tier, route, or rule exists. Name a dispatched run and stop; it reports its own work when it finishes, more accurately than a prediction of it now. State a fact once — "no files changed" is not repeated as "nothing to review here."

## Skills

Match user's request to skill and invoke.

### Planning & Design

| Skill                 | Trigger                                                                                        |
| --------------------- | ---------------------------------------------------------------------------------------------- |
| `grilling`            | "grill me", "stress-test this", "poke holes in this", "interview me about this plan"           |
| `domain-modeling`     | "what should we call this", "pin down the terminology", "record this decision", "write an ADR" |
| `codebase-design`     | "design this module", "what's the right interface here", "is this a deep module"               |
| `codifying-standards` | "make that a rule", "we should always do X", "that's the third time we've fixed this"          |

### Building

| Skill                       | Trigger                                                                                     |
| --------------------------- | ------------------------------------------------------------------------------------------- |
| `implement`                 | `/implement`, "implement issue N", "work issue N", "pick up issue N"                        |
| `tdd`                       | "test-first", "red-green", "write the test first", "add integration tests"                  |
| `prototype`                 | "prototype this", "spike it", "does this state model feel right", "try a few UI variations" |
| `diagnosing-bugs`           | "diagnose this", "debug this", something broken / throwing / failing / slow                 |
| `resolving-merge-conflicts` | "resolve the conflicts", "fix this merge", "finish the rebase"                              |
| `ponytail`                  | "be lazy", "simplest solution", "yagni", "do less", complaints about over-engineering       |

### Review & Ship

| Skill             | Trigger                                                                                             |
| ----------------- | --------------------------------------------------------------------------------------------------- |
| `code-review`     | "review this branch", "review since main", "review my changes", `/code-review`                      |
| `commit-changes`  | "commit", "commit this", "commit my changes", "make a commit", "create a commit", `/commit-changes` |
| `open-pr`         | "open a PR", "open a pull request", "create a PR", "push and open PR", `/open-pr`                   |
| `ponytail-review` | "review for over-engineering", "what can we delete", "is this over-engineered", `/ponytail-review`  |

### Research

| Skill      | Trigger                                                                          |
| ---------- | -------------------------------------------------------------------------------- |
| `research` | "research this", "look up how X works", "gather the API facts", "check the docs" |

### Agent Skills (Issue Tracking & Triage)

**Issue tracker** — GitHub Issues (`github.com/mrwskx/apsu`), via `gh` CLI. External PRs are not a triage surface. See `docs/agents/issue-tracker.md`.

**Triage labels** — Default label vocabulary: `needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`. See `docs/agents/triage-labels.md`.

**Domain docs** — Single-context: `CONTEXT.md` at repo root, `docs/adr/` for past decisions. See `docs/agents/domain.md`.

**Code style** — Conventions tooling can't enforce, across all code. See `docs/agents/code-style.md`.
## Database access
MySQL runs in Docker container `mycv.db` (db `mycv`, user `admin`/`admin`).
Query it with: `bin/db.sh "SQL;"` (or pipe SQL via stdin).
Ask before running destructive statements (DELETE/UPDATE/DROP/TRUNCATE).
