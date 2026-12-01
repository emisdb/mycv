<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\HomeParagraphRequest;
use App\Services\HomeFeedService;
use Illuminate\Http\Request;

class HomeParagraphController extends Controller
{
    private HomeFeedService $home;

    public function __construct(HomeFeedService $home)
    {
        $this->home = $home;
    }

    public function create()
    {
        return $this->form('');
    }

    public function store(HomeParagraphRequest $request)
    {
        $text = $request->input('text');
        if ($request->has('preview')) {
            return $this->form($text, null, true);
        }
        $this->home->saveParagraph($text);

        return redirect()->route('admin.home.index')
            ->with('status', 'Paragraph ' . count($this->home->paragraphs()) . ' created.');
    }

    public function edit(int $paragraph)
    {
        return $this->form($this->find($paragraph), $paragraph);
    }

    public function update(HomeParagraphRequest $request, int $paragraph)
    {
        $this->find($paragraph);
        $text = $request->input('text');
        if ($request->has('preview')) {
            return $this->form($text, $paragraph, true);
        }
        $this->home->saveParagraph($text, $paragraph - 1);

        return redirect()->route('admin.home.index')->with('status', "Paragraph $paragraph updated.");
    }

    public function destroy(int $paragraph)
    {
        $this->find($paragraph);
        $this->home->deleteParagraph($paragraph - 1);

        return redirect()->route('admin.home.index')->with('status', "Paragraph $paragraph deleted.");
    }

    public function move(Request $request, int $paragraph)
    {
        $this->find($paragraph);
        $to = $paragraph + ($request->input('direction') === 'up' ? -1 : 1);
        $this->home->moveParagraph($paragraph - 1, $to - 1);

        return redirect()->route('admin.home.index');
    }

    /** @param int $number 1-based */
    private function find(int $number): string
    {
        $paragraphs = $this->home->paragraphs();
        abort_unless($number >= 1 && $number <= count($paragraphs), 404);

        return $paragraphs[$number - 1];
    }

    private function form(string $text, ?int $number = null, bool $preview = false)
    {
        $cards = $this->home->cards();

        return view('admin.home.paragraph-form', [
            'text' => $text,
            'number' => $number,
            'cards' => $cards,
            'routes' => $this->home->routes(),
            'preview' => $preview ? $this->home->parse([$text], $cards)[0][0] : null,
        ]);
    }
}
