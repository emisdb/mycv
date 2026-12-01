<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\HomeCardRequest;
use App\Services\HomeFeedService;

class HomeCardController extends Controller
{
    private HomeFeedService $home;

    public function __construct(HomeFeedService $home)
    {
        $this->home = $home;
    }

    public function create()
    {
        return $this->form([
            'name' => '', 'color' => 'blue', 'text' => '',
            'dialog' => ['title' => '', 'content' => []],
        ]);
    }

    public function store(HomeCardRequest $request)
    {
        $card = $request->card();
        if ($request->has('preview')) {
            return $this->form($card, null, true);
        }
        $this->home->saveCard($card);

        return redirect()->route('admin.home.index')->with('status', "Card \"{$card['name']}\" created.");
    }

    public function edit(string $card)
    {
        return $this->form($this->find($card), $card);
    }

    public function update(HomeCardRequest $request, string $card)
    {
        $this->find($card);
        $values = $request->card();
        if ($request->has('preview')) {
            return $this->form($values, $card, true);
        }
        $this->home->saveCard($values, $card);
        $renamed = $card !== $values['name'] ? " (renamed from \"$card\"; paragraph references updated)" : '';

        return redirect()->route('admin.home.index')->with('status', "Card \"{$values['name']}\" updated{$renamed}.");
    }

    public function destroy(string $card)
    {
        $this->find($card);
        $usedIn = $this->home->referencedBy($card);
        if ($usedIn) {
            return back()->withErrors([
                'delete' => "\"$card\" is used in paragraph " . implode(', ', $usedIn) . '. Remove those references first.',
            ]);
        }
        $this->home->deleteCard($card);

        return redirect()->route('admin.home.index')->with('status', "Card \"$card\" deleted.");
    }

    private function find(string $name): array
    {
        $card = $this->home->card($name);
        abort_if($card === null, 404);

        return $card;
    }

    private function form(array $card, ?string $original = null, bool $preview = false)
    {
        $data = [
            'card' => $card,
            'original' => $original,
            'usage' => $original ? $this->home->referencedBy($original) : [],
            'preview' => $preview,
            'label' => null,
        ];
        if ($preview || $original) {
            $others = array_filter($this->home->cards(), function ($c) use ($original) {
                return $c['name'] !== $original;
            });
            $data['label'] = $this->home->buttonLabel($card, $others);
        }

        return view('admin.home.card-form', $data);
    }
}
