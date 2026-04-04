<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SubjectController extends Controller
{
    /**
     * Get all subjects
     */
    public function index()
    {
        try {
            $subjects = Subject::where('is_active', true)->get();

            return response()->json([
                'success' => true,
                'data' => $subjects,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch subjects:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch subjects',
            ], 500);
        }
    }

    /**
     * Get single subject
     */
    public function show($id)
    {
        try {
            $subject = Subject::with('classes')->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $subject,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Subject not found',
            ], 404);
        }
    }

    /**
     * Create new subject
     */
    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'code' => 'required|string|max:10|unique:subjects,code',
                'description' => 'nullable|string',
                'color' => 'nullable|string|max:7',
            ]);

            $subject = Subject::create($validated);

            return response()->json([
                'success' => true,
                'message' => 'Subject created successfully',
                'data' => $subject,
            ], 201);
        } catch (\Exception $e) {
            Log::error('Subject creation failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create subject: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update subject
     */
    public function update(Request $request, $id)
    {
        try {
            $subject = Subject::findOrFail($id);

            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'code' => 'required|string|max:10|unique:subjects,code,' . $id,
                'description' => 'nullable|string',
                'color' => 'nullable|string|max:7',
                'is_active' => 'boolean',
            ]);

            $subject->update($validated);

            return response()->json([
                'success' => true,
                'message' => 'Subject updated successfully',
                'data' => $subject,
            ]);
        } catch (\Exception $e) {
            Log::error('Subject update failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to update subject: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete subject
     */
    public function destroy($id)
    {
        try {
            $subject = Subject::findOrFail($id);
            $subject->delete();

            return response()->json([
                'success' => true,
                'message' => 'Subject deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Subject deletion failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete subject: ' . $e->getMessage(),
            ], 500);
        }
    }
}