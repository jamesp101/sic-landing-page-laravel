<?php

namespace App\Actions;

use App\Admin\ActionField;
use App\Admin\ActionInput;
use App\Storage\ContentImages;
use Illuminate\Http\Request;

/** `media.*` actions (JSON): the media library of Rich content images uploaded earlier. */
class MediaActions
{
    /** Every signed-in admin: the listed images are public files already. */
    #[Action(Access::User)]
    public function list(Request $request): array
    {
        $input = ActionInput::validate($request, [
            'cursor' => ActionField::string(['nullable', 'string', 'max:2000']),
            'q' => ActionField::string(['nullable', 'string', 'max:100']),
            'limit' => ActionField::int(['nullable', 'integer', 'min:1']),
        ]);
        $limit = min($input['limit'] ?? ContentImages::DEFAULT_LIMIT, ContentImages::MAX_LIMIT);

        return ContentImages::page($input['cursor'] ?? null, $input['q'] ?? null, $limit);
    }
}
