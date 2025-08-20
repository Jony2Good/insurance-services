<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Tymon\JWTAuth\Facades\JWTAuth;
use Illuminate\Support\Facades\Storage;
use App\Models\PolicyDocument;

class FileController extends Controller
{
     public function getUserIdFromJwt(Request $request): ?int
    {
        $authHeader = $request->header('Authorization');

        if (!$authHeader || !str_starts_with($authHeader, 'Bearer ')) {
            return null;
        }

        $token = substr($authHeader, 7);
        $payload = JWTAuth::setToken($token)->getPayload();

        return $payload->get('sub');
    }

    public function me(Request $request)
    {
        $userId = $this->getUserIdFromJwt($request);

        $policyId = $request->input('number');

        $document = PolicyDocument::where('user_id', $userId)->where('number', $policyId)->first();        

        if (!$document) {
            return response()->json([
                'error' => true,
                'message' => 'Документ с таким номером не найден в базе',
            ], 404);
        };
        $filePath = $document->path;

        if (!Storage::exists($filePath)) {
            return response()->json([
                'error' => true,
                'message' => 'Файл полиса не найден',
            ], 404);
        }

        $fileContent = Storage::get($filePath);

        return response()->json([
            'number' => $policyId,
            'file' => base64_encode($fileContent),
        ]);
    }    
}
