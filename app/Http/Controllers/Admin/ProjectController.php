<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProjectRequest;
use App\Models\Project;
use App\Services\ProjectService;
use Illuminate\Support\Facades\File;

class ProjectController extends Controller
{
    private ProjectService $projects;

    public function __construct(ProjectService $projects)
    {
        $this->projects = $projects;
    }

    public function index()
    {
        return view('admin.projects.index', ['rows' => $this->projects->summaries()]);
    }

    public function create()
    {
        return $this->form(new Project());
    }

    public function store(ProjectRequest $request)
    {
        $project = $this->projects->save($request->validated());

        return redirect()->route('admin.projects.index')->with('status', "Project \"{$project->name}\" created.");
    }

    public function edit(Project $project)
    {
        return $this->form($project);
    }

    public function update(ProjectRequest $request, Project $project)
    {
        $this->projects->save($request->validated(), $project);

        return redirect()->route('admin.projects.index')->with('status', "Project \"{$project->name}\" updated.");
    }

    public function destroy(Project $project)
    {
        $this->projects->delete($project);

        return redirect()->route('admin.projects.index')->with('status', "Project \"{$project->name}\" deleted.");
    }

    private function form(Project $project)
    {
        return view('admin.projects.form', [
            'project' => $project,
            'values' => $project->exists ? $this->projects->values($project) : ['tasks' => [], 'skills' => []],
            'employmentTypes' => $this->projects->employmentTypes(),
            'techTypes' => $this->projects->techTypes(),
            'clients' => $this->projects->clients(),
            'skillOptions' => $this->projects->skillOptions(),
            'features' => $this->projects->features(),
            'folders' => collect(File::directories(public_path('images/projects')))->map(fn($dir) => basename($dir))->sort()->values(),
        ]);
    }
}
