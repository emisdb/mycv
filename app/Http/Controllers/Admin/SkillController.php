<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SkillRequest;
use App\Models\Idea;
use App\Models\Project;
use App\Services\SkillService;
use Illuminate\Support\Facades\File;

class SkillController extends Controller
{
    private SkillService $skills;

    public function __construct(SkillService $skills)
    {
        $this->skills = $skills;
    }

    public function index()
    {
        return view('admin.skills.index', [
            'categories' => $this->skills->categories(),
            'groups' => $this->skills->skills(),
        ]);
    }

    public function create()
    {
        return $this->form(new Idea());
    }

    public function store(SkillRequest $request)
    {
        $skill = $this->skills->save($request->validated());

        return redirect()->route('admin.skills.index')->with('status', "Skill \"{$skill->name}\" created.");
    }

    public function edit(Idea $skill)
    {
        $this->guard($skill);

        return $this->form($skill);
    }

    public function update(SkillRequest $request, Idea $skill)
    {
        $this->guard($skill);
        $this->skills->save($request->validated() + ['projects' => []], $skill);

        return redirect()->route('admin.skills.index')->with('status', "Skill \"{$skill->name}\" updated.");
    }

    public function destroy(Idea $skill)
    {
        $this->guard($skill);
        $referencedBy = $this->skills->referencedBy($skill);
        if ($referencedBy->isNotEmpty()) {
            return back()->withErrors([
                'delete' => "\"{$skill->name}\" is linked from: " . $referencedBy->pluck('name')->implode(', ')
                    . '. Remove those links first.',
            ]);
        }
        $this->skills->delete($skill);

        return redirect()->route('admin.skills.index')->with('status', "Skill \"{$skill->name}\" deleted.");
    }

    private function form(Idea $skill)
    {
        $icon = $skill->exists ? $this->skills->icon($skill) : null;
        $badge = $skill->exists ? $this->skills->badge($skill) : null;

        return view('admin.skills.form', [
            'skill' => $skill,
            'categories' => $this->skills->categories(),
            'text' => $skill->exists ? $this->skills->text($skill) : null,
            'icon' => $icon ? $icon->description : null,
            'badge' => $badge ? $badge->name : null,
            'badgeOrder' => $badge ? $badge->description : null,
            'projects' => Project::orderByDesc('start')->get(['id', 'name', 'start', 'finish']),
            'selected' => $skill->exists ? $skill->projects()->pluck('projects.id')->all() : [],
            'symbols' => collect(File::files(public_path('images/symbols')))->map->getFilename()->sort()->values(),
        ]);
    }

    private function guard(Idea $skill): void
    {
        abort_unless($this->skills->isSkill($skill), 404);
    }
}
