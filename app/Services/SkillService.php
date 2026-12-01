<?php

namespace App\Services;

use App\Models\Idea;
use App\Models\Topic;
use App\Models\Txt;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A skill is an Idea in a category topic under the root topic "technology" (rendered on /skills).
 * Its parts live in other tables:
 *  - long text: txts (language 1), shown instead of the description;
 *  - icon: a dedicated Idea in topic "technologies", linked via idea_to_idea;
 *  - project badge: a dedicated Idea in topic "shorts" (name = label, description = order), linked via idea_to_idea;
 *  - experience period: projects linked via project_to_ideas.
 */
class SkillService
{
    const ROOT = 'technology';
    const ICON_TOPIC = 'technologies';
    const ICON_LINK = 'symbol';
    const BADGE_TOPIC = 'shorts';
    const BADGE_LINK = 'short';
    const LANGUAGE = 1;
    const SORT = 'sort';

    private ?Collection $categories = null;

    /** Category topics in tree order: id => "parent / child" label. */
    public function categories(): Collection
    {
        if ($this->categories === null) {
            $root = Topic::whereNull('topic_id')->where('name', self::ROOT)->firstOrFail();
            $this->categories = $this->branch($root->id, '');
        }
        return $this->categories;
    }

    /** Skills grouped by category topic id. */
    public function skills(): Collection
    {
        return Idea::whereIn('topic_id', $this->categories()->keys())
            ->where('name', '<>', self::SORT)
            ->with(['ideas.topic', 'text' => fn($query) => $query->where('language_id', self::LANGUAGE)])
            ->withCount('projects')
            ->withMin('projects', 'start')
            ->orderBy('name')
            ->get()
            ->groupBy('topic_id');
    }

    public function isSkill(Idea $idea): bool
    {
        return $idea->name !== self::SORT && $this->categories()->has($idea->topic_id);
    }

    public function icon(Idea $skill): ?Idea
    {
        return $this->child($skill, self::ICON_TOPIC);
    }

    public function badge(Idea $skill): ?Idea
    {
        return $this->child($skill, self::BADGE_TOPIC);
    }

    public function text(Idea $skill): ?string
    {
        return $this->txt($skill)->value('txt');
    }

    /**
     * @param array{name:string, description:string, topic_id:int, text?:?string, icon?:?string,
     *              badge?:?string, badge_order?:?int, projects?:int[]} $data
     */
    public function save(array $data, ?Idea $skill = null): Idea
    {
        return DB::transaction(function () use ($data, $skill) {
            $skill ??= new Idea();
            $skill->fill([
                'name' => $data['name'],
                'description' => $data['description'],
                'topic_id' => $data['topic_id'],
            ])->save();

            $this->saveText($skill, $data['text'] ?? null);
            $icon = $data['icon'] ?? null;
            $this->saveChild($skill, self::ICON_TOPIC, self::ICON_LINK, blank($icon) ? null : [
                'name' => Str::slug($skill->name, '') ?: 'icon',
                'description' => $icon,
            ], ['description']);
            $badge = $data['badge'] ?? null;
            $this->saveChild($skill, self::BADGE_TOPIC, self::BADGE_LINK, blank($badge) ? null : [
                'name' => $badge,
                'description' => (string)($data['badge_order'] ?? ''),
            ], ['name', 'description']);
            $skill->projects()->sync($data['projects'] ?? []);

            return $skill;
        });
    }

    /** Ideas (outside this skill) that link to it, e.g. project detail lists. */
    public function referencedBy(Idea $skill): Collection
    {
        return Idea::whereIn('id', DB::table('idea_to_idea')->where('cidea_id', $skill->id)->select('pidea_id'))
            ->get(['id', 'name']);
    }

    /** Deletes the skill with its text, links and own icon/badge ideas. Caller must check referencedBy() first. */
    public function delete(Idea $skill): void
    {
        DB::transaction(function () use ($skill) {
            $children = $skill->ideas()->get();
            Txt::where('idea_id', $skill->id)->delete();
            $skill->projects()->detach();
            $skill->ideas()->detach();
            foreach ($children as $child) {
                $this->deleteIfOrphan($child);
            }
            $skill->delete();
        });
    }

    private function branch(int $parentId, string $prefix): Collection
    {
        $result = collect();
        foreach (Topic::where('topic_id', $parentId)->orderBy('id')->get(['id', 'name']) as $topic) {
            $label = $prefix . $topic->name;
            $result->put($topic->id, $label);
            $result = $result->union($this->branch($topic->id, $label . ' / '));
        }
        return $result;
    }

    private function child(Idea $skill, string $topicName): ?Idea
    {
        return $skill->ideas()->whereHas('topic', fn($query) => $query->where('name', $topicName))->first();
    }

    private function txt(Idea $skill)
    {
        return Txt::where('idea_id', $skill->id)->where('language_id', self::LANGUAGE);
    }

    private function saveText(Idea $skill, ?string $text): void
    {
        $txt = $this->txt($skill)->first();
        if (blank($text)) {
            if ($txt) {
                $txt->delete();
            }
            return;
        }
        $txt ??= new Txt();
        $txt->idea_id = $skill->id;
        $txt->language_id = self::LANGUAGE;
        $txt->txt = $text;
        $txt->save();
    }

    /**
     * Keeps exactly one dedicated child idea in $topicName linked to the skill.
     * $attributes = null removes it; a child shared with other ideas is replaced, never modified.
     */
    private function saveChild(Idea $skill, string $topicName, string $link, ?array $attributes, array $updatable): void
    {
        $child = $this->child($skill, $topicName);
        if ($child && ($attributes === null || $this->linkCount($child) > 1)) {
            $skill->ideas()->detach($child->id);
            $this->deleteIfOrphan($child);
            $child = null;
        }
        if ($attributes === null) {
            return;
        }
        if ($child) {
            $child->update(Arr::only($attributes, $updatable));
            return;
        }
        $child = Idea::create($attributes + [
            'topic_id' => Topic::where('name', $topicName)->firstOrFail()->id,
        ]);
        $skill->ideas()->attach($child->id, ['name' => $link]);
    }

    private function linkCount(Idea $idea): int
    {
        return DB::table('idea_to_idea')->where('cidea_id', $idea->id)->count();
    }

    private function deleteIfOrphan(Idea $idea): void
    {
        if (!$idea->topic || !in_array($idea->topic->name, [self::ICON_TOPIC, self::BADGE_TOPIC], true)) {
            return;
        }
        $used = DB::table('idea_to_idea')->where('cidea_id', $idea->id)->orWhere('pidea_id', $idea->id)->exists()
            || DB::table('project_to_ideas')->where('idea_id', $idea->id)->exists()
            || Txt::where('idea_id', $idea->id)->exists();
        if (!$used) {
            $idea->delete();
        }
    }
}
