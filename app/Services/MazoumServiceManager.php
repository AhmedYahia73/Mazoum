<?php

namespace App\Services;

use App\Models\MazoumService;
use App\Traits\imageTrait;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;

class MazoumServiceManager
{
    use imageTrait;

    private const LOGO_DIRECTORY = 'mazoum_services';
    private const PREVIOUS_WORKS_DIRECTORY = 'mazoum_services/previous_works';

    /**
     * Format a MazoumService item for admin responses.
     */
    public function format(MazoumService $service): array
    {
        return [
            'id'             => $service->id,
            'logo'           => $service->logo,
            'logo_url'       => $service->logo_url,
            'whats'          => $service->whats,
            'instagram'      => $service->instagram,
            'description'    => $service->description,
            'previous_works' => $this->resolvePreviousWorks($service->previous_works ?? []),
            'email'          => $service->email,
            'show_data'      => (bool) $service->show_data,
            'created_at'     => $service->created_at,
            'updated_at'     => $service->updated_at,
        ];
    }

    /**
     * Format a MazoumService item for public API responses.
     */
    public function formatPublic(MazoumService $service): array
    {
        return [
            'id'             => $service->id,
            'logo_url'       => $service->logo_url,
            'whats'          => $service->whats,
            'instagram'      => $service->instagram,
            'description'    => $service->description,
            'previous_works' => $this->resolvePreviousWorks($service->previous_works ?? []),
            'email'          => $service->email,
            'show_data'      => (bool) $service->show_data,
        ];
    }

    /**
     * List all Mazoum services for admin.
     */
    public function listAll(): array
    {
        return MazoumService::orderBy('id', 'asc')
            ->get()
            ->map(fn (MazoumService $item) => $this->format($item))
            ->values()
            ->toArray();
    }

    /**
     * List visible Mazoum services (show_data = true) for public API.
     */
    public function listPublic(): array
    {
        return MazoumService::where('show_data', true)
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn (MazoumService $item) => $this->formatPublic($item))
            ->values()
            ->toArray();
    }

    /**
     * Find a Mazoum service by ID.
     */
    public function findById($id): ?MazoumService
    {
        return MazoumService::find($id);
    }

    /**
     * Store a new Mazoum service.
     */
    public function create(Request $request): MazoumService
    {
        $logoPath = $request->hasFile('logo')
            ? $this->upload($request, 'logo', self::LOGO_DIRECTORY)
            : null;

        $previousWorks = $this->processPreviousWorks($request);

        $password = $request->filled('password')
            ? Hash::make($request->input('password'))
            : null;

        $showData = $request->has('show_data')
            ? filter_var($request->input('show_data'), FILTER_VALIDATE_BOOLEAN)
            : false;

        return MazoumService::create([
            'logo'           => $logoPath,
            'whats'          => $request->input('whats'),
            'instagram'      => $request->input('instagram', $request->input('intgram')),
            'description'    => $request->input('description'),
            'previous_works' => $previousWorks,
            'email'          => $request->input('email'),
            'password'       => $password,
            'show_data'      => $showData,
        ]);
    }

    /**
     * Update an existing Mazoum service.
     */
    public function update(MazoumService $service, Request $request): MazoumService
    {
        $data = [];

        if ($request->has('whats')) {
            $data['whats'] = $request->input('whats');
        }

        if ($request->has('instagram') || $request->has('intgram')) {
            $data['instagram'] = $request->input('instagram', $request->input('intgram'));
        }

        if ($request->has('description')) {
            $data['description'] = $request->input('description');
        }

        if ($request->has('email')) {
            $data['email'] = $request->input('email');
        }

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->input('password'));
        }

        if ($request->has('show_data')) {
            $data['show_data'] = filter_var($request->input('show_data'), FILTER_VALIDATE_BOOLEAN);
        }

        if ($request->hasFile('logo')) {
            $data['logo'] = $this->update_image($request, $service->logo, 'logo', self::LOGO_DIRECTORY);
        }

        if ($request->has('previous_works') || $request->hasFile('previous_works')) {
            $oldWorks = $service->previous_works ?? [];
            $newWorks = $this->processPreviousWorks($request);
            $this->deleteRemovedPreviousWorkFiles($oldWorks, $newWorks);
            $data['previous_works'] = $newWorks;
        }

        if (!empty($data)) {
            $service->update($data);
        }

        return $service->fresh();
    }

    /**
     * Delete a Mazoum service and its stored files.
     */
    public function delete(MazoumService $service): void
    {
        $this->deleteImage($service->logo);

        foreach (($service->previous_works ?? []) as $item) {
            if (is_string($item) && strpos($item, self::PREVIOUS_WORKS_DIRECTORY . '/') === 0) {
                $this->deleteImage($item);
            }
        }

        $service->delete();
    }

    /**
     * Process previous_works input supporting uploaded files, string arrays, or JSON string arrays.
     */
    private function processPreviousWorks(Request $request): array
    {
        $raw = $request->all()['previous_works'] ?? null;

        if ($raw === null || $raw === '') {
            return [];
        }

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [$raw];
        }

        if (!is_array($raw)) {
            return [];
        }

        $processed = [];

        foreach ($raw as $item) {
            if ($item instanceof UploadedFile) {
                $path = $this->uploadFile($item, self::PREVIOUS_WORKS_DIRECTORY);
                if ($path) {
                    $processed[] = $path;
                }
            } elseif (is_string($item) && trim($item) !== '') {
                $processed[] = trim($item);
            } elseif (is_numeric($item)) {
                $processed[] = $item;
            }
        }

        return array_values($processed);
    }

    /**
     * Convert stored previous_works file paths into full public URLs.
     */
    private function resolvePreviousWorks(array $items): array
    {
        return array_values(array_map(function ($item) {
            if (is_string($item) && strpos($item, self::PREVIOUS_WORKS_DIRECTORY . '/') === 0) {
                return url('storage/' . $item);
            }
            return $item;
        }, $items));
    }

    /**
     * Delete previously uploaded previous_works files that were removed during update.
     */
    private function deleteRemovedPreviousWorkFiles(array $oldWorks, array $newWorks): void
    {
        $storageBase = rtrim(url('storage'), '/') . '/';

        $normalizedNew = array_map(function ($item) use ($storageBase) {
            if (is_string($item) && strpos($item, $storageBase) === 0) {
                return substr($item, strlen($storageBase));
            }
            return $item;
        }, $newWorks);

        foreach ($oldWorks as $oldItem) {
            if (
                is_string($oldItem)
                && strpos($oldItem, self::PREVIOUS_WORKS_DIRECTORY . '/') === 0
                && !in_array($oldItem, $normalizedNew, true)
            ) {
                $this->deleteImage($oldItem);
            }
        }
    }
}
