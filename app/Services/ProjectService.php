<?php

namespace App\Services;

use App\Models\Feeds\Projects;
use App\Models\Idea;
use App\Models\Project;
use App\Models\Topic;
use App\Models\Txt;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A project entry (rendered by Feeds\Projects on /projects/{type} and /project/{id}) is a projects row
 * plus project_to_ideas links to:
 *  - one employment type idea (topic proj_emp_type): picks the list it appears in;
 *  - one technology type idea (topic projects/technology): picks the timeline colour;
 *  - skill ideas: the badges;
 *  - one idea of its own details topic under "Individual projects"/"Team corporate projects", whose ideas
 *    (name, type, link, position, tasks_ideas) and subtopics (job, slides) fill the card and the popup;
 *  - one idea of a client topic under "clients" (clients are shared between projects).
 * Links to any other ideas (e.g. the "index" tree) are left untouched.
 */
class ProjectService
{
    const DETAIL_PARENTS = ['individual' => 22, 'team' => 23];
    const DETAIL_FIELDS = ['name' => 'title', 'type' => 'headline', 'position' => 'position', 'link' => 'link'];
    const CLIENT_FIELDS = ['name', 'location', 'link', 'industry'];
    const TASKS = 'tasks_ideas';
    const TASKS_HEADING = 'tasks performed';
    const TASK_LINK = 'jobs';
    const FEATURES = 'features';
    const JOB = 'job';
    const JOB_HEADING = 'job responsibilities';
    const SLIDES = 'slides';

    private SkillService $skills;

    public function __construct(SkillService $skills)
    {
        $this->skills = $skills;
    }

    public function employmentTypes(): Collection
    {
        return Idea::where('topic_id', Projects::TYPE)->whereIn('name', array_keys(self::DETAIL_PARENTS))
            ->orderBy('id')->get(['id', 'name', 'description']);
    }

    public function techTypes(): Collection
    {
        return Idea::where('topic_id', Projects::TECH)->orderBy('id')->get(['id', 'name', 'description']);
    }

    public function clients(): Collection
    {
        return Topic::where('topic_id', Projects::CLIENTS)->orderBy('name')->get(['id', 'name', 'description']);
    }

    /** Task ideas, grouped by feature topic name (web, desktop, emded). */
    public function features(): Collection
    {
        return Idea::whereIn('topic_id', $this->featureTopics()->keys())
            ->with('topic')->orderBy('name')->get()
            ->groupBy(fn(Idea $idea) => $idea->topic->name);
    }

    /** Skills grouped by category label, each with its badge (or null). */
    public function skillOptions(): Collection
    {
        $categories = $this->skills->categories();

        return $this->skills->skills()
            ->sortBy(fn($skills, $topicId) => $categories->keys()->search($topicId))
            ->mapWithKeys(fn($skills, $topicId) => [$categories[$topicId] => $skills->map(fn(Idea $skill) => [
                'id' => $skill->id,
                'name' => $skill->name,
                'badge' => optional($skill->ideas->firstWhere('topic.name', SkillService::BADGE_TOPIC))->name,
            ])]);
    }

    /** One summary row per project, newest first. */
    public function summaries(): Collection
    {
        return Project::with('ideas.topic')->orderByDesc('start')->get()->map(function (Project $project) {
            $parts = $this->parts($project);
            $details = $parts['details'] ? Idea::where('topic_id', $parts['details']->topic_id)->get() : collect();

            return (object)[
                'project' => $project,
                'title' => optional($details->firstWhere('name', 'name'))->description,
                'employment' => optional($parts['employment'])->name,
                'tech' => optional($parts['tech'])->name,
                'client' => $parts['client'] ? $parts['client']->topic->name : null,
                'skills' => $parts['skills']->count(),
            ];
        });
    }

    /** Current form values of a project. */
    public function values(Project $project): array
    {
        $project->load('ideas.topic');
        $parts = $this->parts($project);
        $values = [
            'name' => $project->name,
            'start' => self::month($project->start),
            'finish' => self::month($project->finish),
            'employment_id' => optional($parts['employment'])->id,
            'tech_id' => optional($parts['tech'])->id,
            'skills' => $parts['skills']->pluck('id')->all(),
            'client_id' => $parts['client'] ? $parts['client']->topic_id : null,
            'tasks_heading' => null,
            'tasks' => [],
            'job_heading' => null,
            'job' => null,
            'slides_folder' => null,
            'slides' => null,
        ];
        foreach (self::DETAIL_FIELDS as $field) {
            $values[$field] = null;
        }
        if (!$parts['details']) {
            return $values;
        }

        $topic = $parts['details']->topic;
        $ideas = Idea::where('topic_id', $topic->id)->orderBy('id')->get();
        foreach (self::DETAIL_FIELDS as $name => $field) {
            $values[$field] = optional($ideas->firstWhere('name', $name))->description;
        }
        if ($tasks = $ideas->firstWhere('name', self::TASKS)) {
            $values['tasks_heading'] = $tasks->description;
            $values['tasks'] = $tasks->ideas()->pluck('ideas.id')->all();
        }
        if ($job = $this->section($topic, self::JOB)) {
            $values['job_heading'] = $job->description;
            $values['job'] = $this->lines($job);
        }
        if ($slides = $this->section($topic, self::SLIDES)) {
            $values['slides_folder'] = $slides->description;
            $values['slides'] = $this->lines($slides);
        }

        return $values;
    }

    /** @param array $data validated ProjectRequest input */
    public function save(array $data, ?Project $project = null): Project
    {
        return DB::transaction(function () use ($data, $project) {
            $project = $project ?: new Project();
            $project->fill([
                'name' => $data['name'],
                'start' => self::stamp($data['start']),
                'finish' => self::stamp($data['finish']),
            ])->save();

            $project->load('ideas.topic');
            $parts = $this->parts($project);
            $employment = Idea::findOrFail($data['employment_id']);

            $links = array_merge(
                $parts['other'],
                [$employment->id, (int)$data['tech_id']],
                [$this->saveDetails($project, $parts['details'], $employment, $data)],
                array_map('intval', $data['skills'] ?? [])
            );
            if ($client = $this->clientIdea($data)) {
                $links[] = $client;
            }
            $project->ideas()->sync(array_unique($links));

            return $project;
        });
    }

    /** Deletes the project and its own details topic. Shared clients, skills and tasks stay. */
    public function delete(Project $project): void
    {
        DB::transaction(function () use ($project) {
            $project->load('ideas.topic');
            $details = $this->parts($project)['details'];
            $project->ideas()->detach();
            if ($details && !DB::table('project_to_ideas')
                    ->whereIn('idea_id', Idea::where('topic_id', $details->topic_id)->select('id'))->exists()) {
                $this->deleteTopic($details->topic);
            }
            $project->delete();
        });
    }

    /** Parses "name: description" lines; a line without a colon has a null name. */
    public static function parseLines(?string $text): array
    {
        $result = [];
        foreach (preg_split('/\R/', (string)$text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $pos = strpos($line, ':');
            $result[] = $pos === false
                ? [null, $line]
                : [trim(substr($line, 0, $pos)), trim(substr($line, $pos + 1))];
        }
        return $result;
    }

    /** Month stamp used by projects.start/finish (see DateFormat) => "YYYY-MM". */
    public static function month(int $stamp): string
    {
        $month = $stamp % 12 ?: 12;
        return sprintf('%04d-%02d', 1990 + intdiv($stamp - $month, 12), $month);
    }

    /** "YYYY-MM" => month stamp. */
    public static function stamp(string $month): int
    {
        [$year, $month] = array_map('intval', explode('-', $month));
        return ($year - 1990) * 12 + $month;
    }

    /** Classifies a project's linked ideas; 'details' and 'client' are the linked ideas (with topic). */
    private function parts(Project $project): array
    {
        $categories = $this->skills->categories();
        $parts = ['employment' => null, 'tech' => null, 'skills' => collect(), 'details' => null, 'client' => null, 'other' => []];
        foreach ($project->ideas as $idea) {
            $parent = $idea->topic ? $idea->topic->topic_id : null;
            if ($idea->topic_id == Projects::TYPE) {
                $parts['employment'] = $idea;
            } elseif ($idea->topic_id == Projects::TECH) {
                $parts['tech'] = $idea;
            } elseif ($categories->has($idea->topic_id) && $idea->name !== SkillService::SORT) {
                $parts['skills']->push($idea);
            } elseif (in_array($parent, self::DETAIL_PARENTS)) {
                $parts['details'] = $idea;
            } elseif ($parent == Projects::CLIENTS) {
                $parts['client'] = $idea;
            } else {
                $parts['other'][] = $idea->id;
            }
        }
        return $parts;
    }

    /** Creates or updates the project's details topic; returns the id of its "name" idea to link. */
    private function saveDetails(Project $project, ?Idea $linked, Idea $employment, array $data): int
    {
        $parent = self::DETAIL_PARENTS[$employment->name];
        $topic = $linked ? $linked->topic : null;
        if ($topic) {
            $topic->update(['topic_id' => $parent]);
        } else {
            $topic = Topic::create([
                'name' => Str::limit($project->name, 32, ''),
                'description' => Str::limit($project->name, 128, ''),
                'topic_id' => $parent,
            ]);
        }

        $ideas = Idea::where('topic_id', $topic->id)->orderBy('id')->get();
        foreach (self::DETAIL_FIELDS as $name => $field) {
            $this->setIdea($topic->id, $ideas->firstWhere('name', $name), $name, $data[$field] ?? null);
        }
        $this->saveTasks($topic, $ideas->firstWhere('name', self::TASKS), $data);
        $this->saveSection($topic, self::JOB, ($data['job_heading'] ?? null) ?: self::JOB_HEADING, $data['job'] ?? null);
        $this->saveSection($topic, self::SLIDES, $data['slides_folder'] ?? null, $data['slides'] ?? null);

        return Idea::where('topic_id', $topic->id)->where('name', 'name')->orderBy('id')->value('id');
    }

    private function saveTasks(Topic $topic, ?Idea $tasks, array $data): void
    {
        $ids = array_map('intval', $data['tasks'] ?? []);
        foreach (self::parseLines($data['new_tasks'] ?? null) as [$name, $description]) {
            $ids[] = Idea::create([
                'topic_id' => $this->featureTopic((int)$data['tech_id']),
                'name' => $name ?: Str::limit($description, 64, ''),
                'description' => $description,
            ])->id;
        }
        if (!$ids) {
            // A heading without tasks is kept (some projects show just the heading); clear it to remove the block.
            if ($tasks && filled($data['tasks_heading'] ?? null)) {
                $tasks->ideas()->detach();
                $tasks->update(['description' => $data['tasks_heading']]);
            } elseif ($tasks) {
                $this->deleteIdea($tasks);
            }
            return;
        }

        $tasks = $this->setIdea($topic->id, $tasks, self::TASKS, ($data['tasks_heading'] ?? null) ?: self::TASKS_HEADING);
        $current = $tasks->ideas()->pluck('ideas.id')->all();
        $tasks->ideas()->detach(array_diff($current, $ids));
        foreach (array_unique(array_diff($ids, $current)) as $id) {
            $tasks->ideas()->attach($id, ['name' => self::TASK_LINK]);
        }
    }

    /** Keeps the subtopic's ideas in line with the "name: description" lines, updating them in place. */
    private function saveSection(Topic $topic, string $name, ?string $description, ?string $text): void
    {
        $section = $this->section($topic, $name);
        $lines = self::parseLines($text);
        $existing = $section ? Idea::where('topic_id', $section->id)->orderBy('id')->get() : collect();

        if (!$lines) {
            $existing->each(fn(Idea $idea) => $this->deleteIdea($idea));
            if ($section && !Topic::where('topic_id', $section->id)->exists()) {
                $section->delete();
            }
            return;
        }

        if ($section) {
            $section->update(['description' => $description]);
        } else {
            $section = Topic::create(['name' => $name, 'description' => $description, 'topic_id' => $topic->id]);
        }
        foreach ($lines as $i => [$ideaName, $ideaDescription]) {
            $attributes = ['name' => $ideaName, 'description' => $ideaDescription];
            if ($idea = $existing->get($i)) {
                $idea->update($attributes);
            } else {
                Idea::create($attributes + ['topic_id' => $section->id]);
            }
        }
        $existing->slice(count($lines))->each(fn(Idea $idea) => $this->deleteIdea($idea));
    }

    /** Returns the client idea to link: the client's "name" idea, creating a new client if asked. */
    private function clientIdea(array $data): ?int
    {
        $client = $data['client_id'] ?? null;
        if (blank($client)) {
            return null;
        }
        if ($client === 'new') {
            $topic = Topic::create([
                'name' => Str::limit($data['client_name'], 32, ''),
                'description' => Str::limit($data['client_name'], 128, ''),
                'topic_id' => Projects::CLIENTS,
            ]);
            foreach (self::CLIENT_FIELDS as $field) {
                $this->setIdea($topic->id, null, $field, $data['client_' . $field] ?? null);
            }
            $client = $topic->id;
        }

        $ideas = Idea::where('topic_id', $client)->orderBy('id')->get();
        $idea = $ideas->firstWhere('name', 'name') ?: $ideas->first()
            ?: Idea::create(['topic_id' => $client, 'name' => 'name', 'description' => Topic::findOrFail($client)->description]);

        return $idea->id;
    }

    private function setIdea(int $topicId, ?Idea $idea, string $name, ?string $value): ?Idea
    {
        if (blank($value)) {
            if ($idea) {
                $this->deleteIdea($idea);
            }
            return null;
        }
        if ($idea) {
            $idea->update(['description' => $value]);
            return $idea;
        }
        return Idea::create(['topic_id' => $topicId, 'name' => $name, 'description' => $value]);
    }

    private function section(Topic $topic, string $name): ?Topic
    {
        return Topic::where('topic_id', $topic->id)->where('name', $name)->orderBy('id')->first();
    }

    private function lines(Topic $section): string
    {
        return Idea::where('topic_id', $section->id)->orderBy('id')->get()
            ->map(fn(Idea $idea) => $idea->name . ': ' . $idea->description)->implode("\n");
    }

    private function featureTopics(): Collection
    {
        $root = Topic::whereNull('topic_id')->where('name', self::FEATURES)->firstOrFail();
        return Topic::where('topic_id', $root->id)->orderBy('id')->pluck('name', 'id');
    }

    /** Feature topic for new tasks: the one named like the technology type (web, desktop, emded). */
    private function featureTopic(int $techId): int
    {
        $topics = $this->featureTopics();
        $id = $topics->search(Idea::whereKey($techId)->value('name'));
        return $id !== false ? $id : $topics->keys()->first();
    }

    /** Deletes an idea owned by a project with every link to it. */
    private function deleteIdea(Idea $idea): void
    {
        DB::table('idea_to_idea')->where('pidea_id', $idea->id)->orWhere('cidea_id', $idea->id)->delete();
        DB::table('project_to_ideas')->where('idea_id', $idea->id)->delete();
        Txt::where('idea_id', $idea->id)->delete();
        $idea->delete();
    }

    private function deleteTopic(Topic $topic): void
    {
        Topic::where('topic_id', $topic->id)->get()->each(fn(Topic $sub) => $this->deleteTopic($sub));
        Idea::where('topic_id', $topic->id)->get()->each(fn(Idea $idea) => $this->deleteIdea($idea));
        $topic->delete();
    }
}
