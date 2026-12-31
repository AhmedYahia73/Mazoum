<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MazoumServiceManager;

class MazoumServiceController extends Controller
{
    private MazoumServiceManager $serviceManager;

    public function __construct(MazoumServiceManager $serviceManager)
    {
        $this->serviceManager = $serviceManager;
    }

    /**
     * Return visible Mazoum services (show_data = true) without authentication.
     */
    public function index()
    {
        return response()->json([
            'status'          => true,
            'mazoum_services' => $this->serviceManager->listPublic(),
        ], 200);
    }

    /**
     * Show a single visible Mazoum service without authentication.
     */
    public function show($id)
    {
        $service = $this->serviceManager->findById($id);

        if (!$service || !$service->show_data) {
            return response()->json([
                'status'  => false,
                'message' => 'Mazoum service not found',
            ], 404);
        }

        return response()->json([
            'status'         => true,
            'mazoum_service' => $this->serviceManager->formatPublic($service),
        ], 200);
    }
}
