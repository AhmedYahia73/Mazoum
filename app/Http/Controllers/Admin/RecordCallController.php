<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RecordCall;
use App\Models\User;
use App\Services\RecordCallService;
use App\Traits\imageTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class RecordCallController extends Controller
{
    use imageTrait;

    private RecordCallService $recordCallService;

    public function __construct(RecordCallService $recordCallService)
    {
        $this->recordCallService = $recordCallService;
    }

    /**
     * Fetch paginated users (user_type = user) with their latest incoming UserChat message,
     * ordered by unread messages (newest first) then the rest.
     */
    public function users(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'per_page' => 'nullable|integer|min:1|max:100',
            'page'     => 'nullable|integer|min:1',
            'search'   => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $perPage = (int) $request->input('per_page', 15);
        $search  = $request->input('search');

        $users = $this->recordCallService->getUsersWithLatestMessage($search, $perPage);

        return response()->json([
            'status' => true,
            'data'   => $users,
        ], 200);
    }

    /**
     * Fetch all call recordings for a given user_id.
     */
    public function fetchByUser($user_id)
    {
        $user = User::find($user_id);
        if (!$user) {
            return response()->json([
                'status'  => false,
                'message' => 'User not found',
            ], 404);
        }

        $calls = RecordCall::where('user_id', $user_id)
            ->latest()
            ->get();

        return response()->json([
            'status' => true,
            'data'   => $calls,
        ], 200);
    }

    /**
     * Store a new call recording for a user.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
            'call'    => 'required|file',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $path = $this->upload($request, 'call', 'record_calls');

        $recordCall = RecordCall::create([
            'user_id' => $request->user_id,
            'call'    => $path,
        ]);

        return response()->json([
            'status'  => true,
            'message' => 'Record call created successfully',
            'data'    => $recordCall,
        ], 201);
    }

    /**
     * Delete the call file from the server first, then delete the record.
     */
    public function destroy($id)
    {
        $recordCall = RecordCall::find($id);
        if (!$recordCall) {
            return response()->json([
                'status'  => false,
                'message' => 'Record call not found',
            ], 404);
        }

        // Delete the file from storage/app/public first using the raw DB path
        $rawPath = $recordCall->getRawOriginal('call');
        $this->deleteImage($rawPath);

        $recordCall->delete();

        return response()->json([
            'status'  => true,
            'message' => 'Record call deleted successfully',
        ], 200);
    }
}
