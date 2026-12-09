<?php

namespace App\Http\Requests\Admin;

use App\Support\LandingContent;
use App\Support\MapLink;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateContentRequest extends FormRequest
{
    /** @var array<int, array{lat: float, lng: float}|null> Coordinates read from each map point's link. */
    private array $mapPoints = [];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $image = ['nullable', 'string', 'max:500', 'regex:#^/storage/uploads/[A-Za-z0-9._-]+$#'];

        return [
            'locale' => ['required', Rule::in(LandingContent::LOCALES)],
            'version' => ['required', 'string'],
            'content' => ['required', 'array'],
            'content.*' => ['array'],

            'content.location.map_embed_url' => ['nullable', 'url', 'starts_with:https://www.google.com/maps/embed'],
            'content.location.points' => ['array', 'max:'.LandingContent::MAX_MAP_POINTS],
            'content.location.points.*.map_link' => ['nullable', 'string', 'max:2000'],
            'content.brand.email' => ['nullable', 'email'],
            'content.campaign.offer_ends_at' => ['nullable', 'date_format:Y-m-d'],
            'content.campaign.show_countdown' => ['boolean'],

            'content.brand.logo' => $image,
            'content.brand.logo_footer' => $image,
            'content.seo.og_image' => $image,
            'content.hero.image' => $image,
            'content.hero.image_mobile' => $image,
            'content.project.image' => $image,
            'content.project.features' => ['array', 'max:'.\App\Support\LandingContent::PROJECT_COLUMNS],
            'content.plots.image' => $image,
            'content.gallery.images' => ['array', 'max:24'],
            'content.gallery.images.*.url' => ['required', ...array_slice($image, 1)],
            'content.gallery.images.*.alt' => ['nullable', 'string', 'max:200'],
            'content.experience.projects.*.image' => $image,

            'content.amenities.items.*.icon' => [Rule::in(LandingContent::AMENITY_ICONS)],
            'content.payment.plans.*.highlight' => ['boolean'],

            'content.sections' => ['array'],
            'content.sections.*.key' => ['required', Rule::in(LandingContent::SECTION_KEYS)],
            'content.sections.*.enabled' => ['boolean'],
        ];
    }

    /** Each map point's link must lead to a spot we can pin on the map. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach ((array) $this->input('content.location.points', []) as $i => $point) {
                $link = is_array($point) ? trim((string) ($point['map_link'] ?? '')) : '';
                $this->mapPoints[$i] = $link === '' ? null : MapLink::coordinates($link);
                if ($link !== '' && $this->mapPoints[$i] === null) {
                    $validator->errors()->add(
                        "content.location.points.$i.map_link",
                        'Couldn’t find the location in this link. In Google Maps, click the exact spot, then Share → Copy link, and paste it here (or type the coordinates, e.g. 25.2861, 55.7493).',
                    );
                }
            }
        }];
    }

    /** Store the coordinates with each point, so the page can place the markers without any lookups. */
    protected function passedValidation(): void
    {
        $content = $this->input('content');
        foreach ($this->mapPoints as $i => $coords) {
            if (isset($content['location']['points'][$i]) && is_array($content['location']['points'][$i])) {
                $content['location']['points'][$i]['lat'] = $coords['lat'] ?? null;
                $content['location']['points'][$i]['lng'] = $coords['lng'] ?? null;
            }
        }
        $this->merge(['content' => $content]);
    }

    public function messages(): array
    {
        return [
            'content.location.map_embed_url.starts_with' => 'Use the Google Maps "Embed a map" URL (https://www.google.com/maps/embed?...).',
        ];
    }
}
