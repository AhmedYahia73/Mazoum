<?php

namespace App\Services;

use App\Models\Portfolio;
use App\Traits\imageTrait;
use Illuminate\Http\Request;

class PortfolioService
{
    use imageTrait;

    private const DIRECTORY = 'portfolios';

    /**
     * Format a portfolio item for admin responses.
     */
    public function format(Portfolio $portfolio): array
    {
        return [
            'id'         => $portfolio->id,
            'name'       => $portfolio->name,
            'logo'       => $portfolio->logo,
            'logo_url'   => $portfolio->logo_url,
            'link'       => $portfolio->link,
            'created_at' => $portfolio->created_at,
            'updated_at' => $portfolio->updated_at,
        ];
    }

    /**
     * List all portfolios for admin.
     */
    public function listAll(): array
    {
        return Portfolio::orderBy('id', 'asc')
            ->get()
            ->map(fn (Portfolio $item) => $this->format($item))
            ->values()
            ->toArray();
    }

    /**
     * List portfolios for public API consumers.
     */
    public function listPublic(): array
    {
        return Portfolio::orderBy('id', 'asc')
            ->get()
            ->map(fn (Portfolio $item) => [
                'id'       => $item->id,
                'name'     => $item->name,
                'logo_url' => $item->logo_url,
                'link'     => $item->link,
            ])
            ->values()
            ->toArray();
    }

    /**
     * Find a portfolio by ID.
     */
    public function findById($id): ?Portfolio
    {
        return Portfolio::find($id);
    }

    /**
     * Store a new portfolio item with uploaded logo.
     */
    public function create(Request $request): Portfolio
    {
        $logoPath = $this->upload($request, 'logo', self::DIRECTORY);

        return Portfolio::create([
            'name' => $request->input('name'),
            'logo' => $logoPath,
            'link' => $request->input('link'),
        ]);
    }

    /**
     * Update an existing portfolio item.
     */
    public function update(Portfolio $portfolio, Request $request): Portfolio
    {
        $data = [];

        if ($request->has('name')) {
            $data['name'] = $request->input('name');
        }

        if ($request->has('link')) {
            $data['link'] = $request->input('link');
        }

        if ($request->hasFile('logo')) {
            $data['logo'] = $this->update_image($request, $portfolio->logo, 'logo', self::DIRECTORY);
        }

        if (!empty($data)) {
            $portfolio->update($data);
        }

        return $portfolio->fresh();
    }

    /**
     * Delete a portfolio item and remove its logo from storage.
     */
    public function delete(Portfolio $portfolio): void
    {
        $this->deleteImage($portfolio->logo);
        $portfolio->delete();
    }
}
