<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MyDataController
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $organization = $user->currentOrganization;

        $data = [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'document' => $user->document,
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'organization_membership' => $organization ? [
                'organization_id' => $organization->id,
                'organization_name' => $organization->name,
                'role' => $user->getRoleForOrganization($organization),
                'joined_at' => $user->created_at?->toIso8601String(),
            ] : null,
        ];

        return response()->json($data);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'document' => ['nullable', 'string', 'max:20'],
            'email' => ['sometimes', 'email', 'max:255', 'unique:users,email,' . $request->user()->id],
        ]);

        $user = $request->user();
        $user->update($validated);

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'document' => $user->document,
                'created_at' => $user->created_at?->toIso8601String(),
            ],
        ]);
    }

    public function export(Request $request): \Illuminate\Http\Response
    {
        $format = $request->query('format', 'json');
        $user = $request->user();
        $organization = $user->currentOrganization;

        $data = [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'document' => $user->document,
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'organization_membership' => $organization ? [
                'organization_id' => $organization->id,
                'organization_name' => $organization->name,
                'role' => $user->getRoleForOrganization($organization),
                'joined_at' => $user->created_at?->toIso8601String(),
            ] : null,
            'exported_at' => now()->toIso8601String(),
        ];

        if ($format === 'csv') {
            $csv = "campo,valor\n";
            $csv .= "user_id,{$data['user']['id']}\n";
            $csv .= "user_name,{$data['user']['name']}\n";
            $csv .= "user_email,{$data['user']['email']}\n";
            $csv .= "user_phone,{$data['user']['phone']}\n";
            $csv .= "user_document,{$data['user']['document']}\n";
            $csv .= "user_created_at,{$data['user']['created_at']}\n";
            if ($data['organization_membership']) {
                $csv .= "org_id,{$data['organization_membership']['organization_id']}\n";
                $csv .= "org_name,{$data['organization_membership']['organization_name']}\n";
                $csv .= "org_role,{$data['organization_membership']['role']}\n";
                $csv .= "org_joined_at,{$data['organization_membership']['joined_at']}\n";
            }
            $csv .= "exported_at,{$data['exported_at']}\n";

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="meus-dados-neezor.csv"',
            ]);
        }

        return response(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="meus-dados-neezor.json"',
        ]);
    }
}