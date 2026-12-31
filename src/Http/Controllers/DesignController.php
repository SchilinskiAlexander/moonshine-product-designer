<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Design;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignTemplate;
use SchilinskiAlexander\MoonShineProductDesigner\Models\TemplateSize;
use SchilinskiAlexander\MoonShineProductDesigner\Support\Designable;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignOwner;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignValidator;
use SchilinskiAlexander\MoonShineShop\Channels\ChannelContext;

/**
 * Gestaltungen anlegen, laden und ändern; nur für den Eigentümer.
 */
final class DesignController extends Controller
{
    public function __construct(
        private readonly DesignOwner $owner,
        private readonly DesignValidator $validator,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'size_id' => ['required', 'integer'],
            'document' => ['required', 'array'],
        ]);

        [$product, $template] = Designable::resolve((int) $data['product_id']);
        $size = $this->size($template, (int) $data['size_id']);
        $this->validator->validate($template, $size, $data['document']);

        $design = Design::query()->create([
            ...$this->owner->attributes(),
            'template_id' => $template->id,
            'product_id' => $product->id,
            'size_id' => $size->id,
            'channel_key' => app(ChannelContext::class)->current()->key,
            'document' => $data['document'],
        ]);

        return response()->json(self::payload($design), 201);
    }

    public function show(string $design): JsonResponse
    {
        return response()->json(self::payload($this->find($design)));
    }

    public function update(Request $request, string $design): JsonResponse
    {
        $model = $this->find($design);

        if ($model->isLocked()) {
            return response()->json(['message' => __('moonshine-product-designer::designer.errors.locked')], 409);
        }

        $data = $request->validate([
            'size_id' => ['required', 'integer'],
            'document' => ['required', 'array'],
        ]);

        [, $template] = Designable::resolve($model->product_id);
        $size = $this->size($template, (int) $data['size_id']);
        // Logos, die schon in der Gestaltung stecken (z. B. aus einer Kopie), bleiben erlaubt.
        $this->validator->validate($template, $size, $data['document'], $model->assetIds());

        $model->update(['template_id' => $template->id, 'size_id' => $size->id, 'document' => $data['document']]);

        return response()->json(self::payload($model));
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(Design $design): array
    {
        return [
            'id' => $design->uuid,
            'number' => $design->number(),
            'product_id' => $design->product_id,
            'size_id' => $design->size_id,
            'document' => $design->document,
            'locked' => $design->isLocked(),
        ];
    }

    private function find(string $uuid): Design
    {
        return $this->owner->scope(Design::query())->where('uuid', $uuid)->firstOrFail();
    }

    private function size(DesignTemplate $template, int $id): TemplateSize
    {
        $size = $template->sizes->firstWhere('id', $id);

        if (! $size instanceof TemplateSize) {
            throw ValidationException::withMessages(['size_id' => [__('moonshine-product-designer::designer.errors.size')]]);
        }

        return $size;
    }
}
