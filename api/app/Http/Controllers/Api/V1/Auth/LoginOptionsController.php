<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Services\Auth\LoginSettings;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

class LoginOptionsController
{
    #[OA\Get(path: '/auth/options', operationId: 'loginOptions', tags: ['Auth'], responses: [new OA\Response(response: 200, description: '公开登录选项，仅返回 username_login 布尔值。', content: new OA\JsonContent(allOf: [new OA\Schema(ref: '#/components/schemas/ApiSuccessEnvelope'), new OA\Schema(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/LoginOptions')])]))])]
    public function __invoke(LoginSettings $settings): JsonResponse
    {
        return ApiResponse::success($settings->settings());
    }
}
