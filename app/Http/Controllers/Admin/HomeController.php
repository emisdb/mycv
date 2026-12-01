<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\HomeFeedService;

class HomeController extends Controller
{
    public function index(HomeFeedService $home)
    {
        $cards = $home->cards();
        $names = array_column($cards, 'name');
        [$paragraphs] = $home->parse($home->paragraphs(), $cards);
        $buttons = array_map(function ($card) use ($home, $cards) {
            return $home->buttonLabel($card, $cards);
        }, $cards);

        return view('admin.home.index', [
            'paragraphs' => $paragraphs,
            'sources' => $home->paragraphs(),
            'cards' => $cards,
            'buttons' => array_combine($names, $buttons),
            'usage' => array_combine($names, array_map([$home, 'referencedBy'], $names)),
        ]);
    }
}
