<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MazoumServiceManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class MazoumServiceController extends Controller
{
    private MazoumServiceManager $serviceManager;

    public function __construct(MazoumServiceManager $serviceManager)
    {
        $this->serviceManager = $serviceManager;
    }

    /**
     * List all Mazoum services.
     */
    public function index()
    {
        return response()->json([
            'status'          => true,
            'mazoum_services' => $this->serviceManager->listAll(),
        ], 200);
    }

    /**
     * Show a single Mazoum service.
     */
    public function show($id)
    {
        $service = $this->serviceManager->findById($id);

        if (!$service) {
            return response()->json([
                'status'  => false,
                'message' => 'Mazoum service not found',
            ], 404);
        }

        return response()->json([
            'status'         => true,
            'mazoum_service' => $this->serviceManager->format($service),
        ], 200);
    }

    /**
     * Store a new Mazoum service.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($this->normalizeInput($request), [
            'logo'           => 'required|image|mimes:jpeg,png,jpg,gif,webp,svg|max:5120',
            'whats'          => 'nullable|string|max:255',
            'instagram'      => 'nullable|string|max:255',
            'intgram'        => 'nullable|string|max:255',
            'description'    => 'nullable|string',
            'previous_works' => 'nullable',
            'email'          => 'nullable|email|max:255',
            'password'       => 'nullable|string|min:6|max:255',
            'show_data'      => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'validation error',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $service = $this->serviceManager->create($request);

        return response()->json([
            'status'         => true,
            'message'        => 'You add data success',
            'mazoum_service' => $this->serviceManager->format($service),
        ], 201);
    }

    /**
     * Update an existing Mazoum service.
     */
    public function update(Request $request, $id)
    {
        $service = $this->serviceManager->findById($id);

        if (!$service) {
            return response()->json([
                'status'  => false,
                'message' => 'Mazoum service not found',
            ], 404);
        }

        $validator = Validator::make($this->normalizeInput($request), [
            'logo'           => 'sometimes|image|mimes:jpeg,png,jpg,gif,webp,svg|max:5120',
            'whats'          => 'nullable|string|max:255',
            'instagram'      => 'nullable|string|max:255',
            'intgram'        => 'nullable|string|max:255',
            'description'    => 'nullable|string',
            'previous_works' => 'nullable',
            'email'          => 'nullable|email|max:255',
            'password'       => 'nullable|string|min:6|max:255',
            'show_data'      => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'validation error',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $updated = $this->serviceManager->update($service, $request);

        return response()->json([
            'status'         => true,
            'message'        => 'You update data success',
            'mazoum_service' => $this->serviceManager->format($updated),
        ], 200);
    }

    /**
     * Normalize form-data string booleans ("true"/"false") for validation.
     */
    private function normalizeInput(Request $request): array
    {
        $input = $request->all();

        if (isset($input['show_data']) && is_string($input['show_data'])) {
            $lower = strtolower(trim($input['show_data']));
            if ($lower === 'true') {
                $input['show_data'] = true;
            } elseif ($lower === 'false') {
                $input['show_data'] = false;
            }
        }

        return $input;
    }

    /**
     * Delete a Mazoum service from storage and database.
     */
    public function destroy($id)
    {
        $service = $this->serviceManager->findById($id);

        if (!$service) {
            return response()->json([
                'status'  => false,
                'message' => 'Mazoum service not found',
            ], 404);
        }

        $this->serviceManager->delete($service);

        return response()->json([
            'status'  => true,
            'message' => 'You delete data success',
        ], 200);
    }
}
