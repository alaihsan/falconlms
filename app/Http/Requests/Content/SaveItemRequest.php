<?php

namespace App\Http\Requests\Content;

use App\Addons\AddonManager;
use App\Addons\H5p\H5pAddon;
use App\Addons\H5p\H5pSettings;
use App\Enums\ItemType;
use App\Models\Item;
use App\Models\Space;
use App\Support\Uploads;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveItemRequest extends FormRequest
{
    /**
     * The space the item is created in or already belongs to.
     */
    public function space(): Space
    {
        $space = $this->route('space');

        if ($space instanceof Space) {
            return $space;
        }

        /** @var Item $item */
        $item = $this->route('item');

        return $item->space;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $space = $this->space();
        $h5pEnabled = app(AddonManager::class)->isInstalled(H5pAddon::ID);

        $types = $space->isCourse()
            ? [ItemType::Material, ItemType::Assignment]
            : [ItemType::Material, ItemType::Assignment, ItemType::Link];

        if ($h5pEnabled) {
            $types[] = ItemType::H5p;
        }

        $isCreate = $this->route('item') === null;

        return [
            'type' => [$isCreate ? 'required' : 'prohibited', Rule::enum(ItemType::class)->only($types)],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:200000'],
            'url' => ['nullable', 'required_if:type,link', 'url:http,https', 'max:2000'],
            'due_at' => ['nullable', 'date'],
            'max_points' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'publish' => ['boolean'],
            'scheduled_at' => $space->isCourse() ? ['nullable', 'date', 'after:now'] : ['prohibited'],
            'h5p_file' => $h5pEnabled
                ? [
                    $isCreate && $this->input('type') === ItemType::H5p->value ? 'required_without_all:h5p_studio,h5p_content' : 'nullable',
                    'nullable',
                    'file',
                    'max:'.config('falcon.uploads.max_kilobytes'),
                    'extensions:h5p,zip',
                ]
                : ['prohibited'],
            'h5p_studio' => $h5pEnabled ? ['nullable', 'string', 'max:200000'] : ['prohibited'],
            'h5p_content' => $h5pEnabled ? ['nullable', 'array:library,params'] : ['prohibited'],
            'h5p_content.library' => ['required_with:h5p_content', 'string', 'max:300'],
            'h5p_content.params' => ['required_with:h5p_content', 'string', 'max:5000000'],
            'h5p_settings' => $h5pEnabled ? ['nullable', 'array'] : ['prohibited'],
            'h5p_settings.scoring_mode' => ['nullable', Rule::in(H5pSettings::SCORING_MODES)],
            'h5p_settings.max_attempts' => ['nullable', 'integer', 'min:0', 'max:100'],
            'h5p_settings.resume_enabled' => ['nullable', 'boolean'],
            'h5p_settings.allow_download' => ['nullable', 'boolean'],
            'h5p_settings.show_copyright' => ['nullable', 'boolean'],
            'h5p_settings.show_attempts' => ['nullable', 'boolean'],
            'h5p_settings.show_learner_report' => ['nullable', 'boolean'],
            'files' => ['array', 'max:20'],
            'files.*' => Uploads::rules(),
            'links' => ['array', 'max:20'],
            'links.*' => ['url:http,https', 'max:2000'],
            'remove_attachments' => ['array'],
            'remove_attachments.*' => ['integer'],
            'also_save_to_library' => ['boolean'],
            // Folders belong to libraries and topics to classes, always of this same space.
            'folder_id' => $space->isCourse()
                ? ['prohibited']
                : ['nullable', 'integer', Rule::exists('folders', 'id')->where('space_id', $space->id)->whereNull('deleted_at')],
            'topic_id' => $space->isCourse()
                ? ['nullable', 'integer', Rule::exists('topics', 'id')->where('space_id', $space->id)]
                : ['prohibited'],
        ];
    }
}
