<?php

namespace App\Http\Controllers;

use App\Item;
use App\User;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TagController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return Application|Factory|View
     */
    public function index(Request $request): \Illuminate\View\View
    {
        $trash = (bool) $request->input('trash');

        $data['apps'] = Item::ofType('tag')->where('id', '>', 0)->orderBy('title', 'asc')->get();
        // The home tag cannot be put in the trash, but if it is there this is
        // where the admin restores it
        $data['trash'] = Item::ofType('tag')->onlyTrashed()->get();
        if ($trash) {
            return view('tags.trash', $data);
        } else {
            return view('tags.list', $data);
        }
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Application|Factory|View
     */
    public function create(): \Illuminate\View\View
    {
        $data = [];

        return view('tags.create', $data);
    }

    /**
     * The fields the tag form sends, plus the tag's address, made from its
     * title. The form only has a role field in roles mode.
     */
    private function fields(Request $request): array
    {
        $names = ['title', 'colour', 'icon', 'pinned'];
        if (config('app.auth_roles_enable')) {
            $names[] = 'role';
        }

        return ['url' => str_slug($request->title, '-', 'en_US')] + $request->only($names);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $validatedData = $request->validate([
            'title' => 'required|string|max:255',
            'colour' => 'nullable|hex_color',
            'file' => 'image'
        ]);

        if ($request->hasFile('file')) {
            $path = $request->file('file')->store('icons', 'public');
            $request->merge([
                'icon' => $path,
            ]);
        }

        Item::create($this->fields($request) + [
            'type' => 1,
            'user_id' => User::currentUser()->getId(),
        ]);

        $route = route('dash', []);

        return redirect($route)
            ->with('success', __('app.alert.success.tag_created'));
    }

    /**
     * Display the specified resource.
     *
     * @param $slug
     */
    public function show($slug, Request $request): View
    {
        $item = Item::tagPage($slug, $request)->firstOrFail();
        $data['apps'] = $item->children()->forRoles($request)->openTo($request)
            ->pinned()->orderBy('order', 'asc')->get();
        $data['tag'] = $item->id;
        // Only read when the pin list is output, which visitors do not get
        $data['all_apps'] = $item->children()->cursor();

        $data['taglist'] = Item::ofType('tag')->where('id', '>', 0)->withTilesFor($request)
            ->orderBy('title', 'asc')->get();

        return view('welcome', $data);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(int $id): View
    {
        $item = Item::ofType('tag')->findOrFail($id)->changeableOrFail();

        // show the edit form and pass the nerd
        return view('tags.edit')
            ->with('item', $item);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $tag = Item::ofType('tag')->findOrFail($id)->changeableOrFail();

        $validatedData = $request->validate([
            'title' => 'required|string|max:255',
            'colour' => 'nullable|hex_color',
            'file' => 'image'
        ]);

        if ($request->hasFile('file')) {
            $path = $request->file('file')->store('icons', 'public');
            $request->merge([
                'icon' => $path,
            ]);
        }

        $fields = $this->fields($request);
        // The home tag's title is a translation key until it is changed, and
        // the form shows it translated
        if ($request->title === $tag->title) {
            unset($fields['title']);
        }
        $tag->update($fields);

        $route = route('dash', []);

        return redirect($route)
        ->with('success', __('app.alert.success.tag_updated'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        if ($request->input('force')) {
            Item::ofType('tag')->withTrashed()->findOrFail($id)->deletableOrFail()->forceDelete();
        } else {
            Item::ofType('tag')->findOrFail($id)->deletableOrFail()->delete();
        }

        $route = route('tags.index', []);

        return redirect($route)
            ->with('success', __('app.alert.success.item_deleted'));
    }

    /**
     * Restore the specified resource from soft deletion.
     */
    public function restore(int $id): RedirectResponse
    {
        Item::ofType('tag')->withTrashed()->findOrFail($id)->changeableOrFail()->restore();
        $route = route('tags.index', []);

        return redirect($route)
            ->with('success', __('app.alert.success.item_restored'));
    }

    /**
     * Add item to tag. The visitor has to be allowed to change the item, but
     * not the tag: everyone's items go under the home tag and shared tags.
     *
     * @param $tag
     * @param $item
     * @return int 1|0
     */
    public function add($tag, $item): int
    {
        $tag = Item::ofType('tag')->find($tag);
        $item = Item::find($item);
        if ($tag && $item) {
            // only add items, not cats
            if ((int) $item->type === 0) {
                $tag->children()->syncWithoutDetaching($item->changeableOrFail());

                return 1;
            }
        }

        return 0;
    }
}
