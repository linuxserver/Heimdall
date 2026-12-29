<?php

namespace App\Http\Controllers;

use App\Item;
use App\Services\ItemBackup;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

class ItemRestController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): Collection
    {
        return ItemBackup::rows();
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return void
     */
    public function create()
    {
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): object
    {
        // An older backup can hold any colour. It is read like that of a stored
        // item, so the app is not lost over it.
        if (is_string($request->input('colour'))) {
            $request->merge([
                'colour' => (new Item(['colour' => $request->input('colour')]))->colour,
            ]);
        }

        // Imports pass tags as an array of tag titles so they can round-trip
        // across instances. They are resolved into local tag ids (creating any
        // that don't yet exist) only once the item is saved, so that an item
        // that is refused leaves no tags behind.
        // When no tags are supplied the item gets none.
        $hasTags = $request->has('tags');
        $tags = $request->input('tags');
        $request->merge(['tags' => []]);

        $item = ItemController::storelogic($request);

        if ($hasTags) {
            ItemController::fileUnder($item, $this->resolveTags($tags));
        }

        if ($item) {
            return (object) ['status' => 'OK'];
        }

        return (object) ['status' => 'FAILED'];
    }

    /**
     * Resolve an incoming list of tags into tag ids.
     *
     * Numeric 0 (or "0") maps to the root/default dashboard. Every other entry
     * is the title of another tag, never that of the root one, which exports
     * leave out: an existing tag with that title is reused, and a missing one
     * is created. The lookup keeps the operation idempotent so importing many
     * items that share a tag title only ever creates one tag.
     *
     * @param  mixed  $tags
     * @return array<int, int>
     */
    private function resolveTags($tags): array
    {
        if (! is_array($tags)) {
            return [0];
        }

        $ids = [];

        foreach ($tags as $tag) {
            if ($tag === 0 || $tag === '0') {
                $ids[] = 0;
                continue;
            }

            $title = is_string($tag) ? trim($tag) : $tag;

            if ($title === '' || $title === null) {
                continue;
            }

            $existing = Item::where('type', '1')
                ->where('id', '!=', 0)
                ->where('title', $title)
                ->first();

            if ($existing) {
                $ids[] = (int) $existing->id;
                continue;
            }

            $created = Item::create([
                'title' => $title,
                'type' => '1',
                'url' => str_slug($title, '-', 'en_US'),
                'user_id' => User::currentUser()->getId(),
            ]);

            $ids[] = (int) $created->id;
        }

        $ids = array_values(array_unique($ids));

        return empty($ids) ? [0] : $ids;
    }

    /**
     * Display the specified resource.
     */
    public function show(Item $item): Response
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Item $item): Response
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Item $item): Response
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Item $item): Response
    {
        //
    }
}
