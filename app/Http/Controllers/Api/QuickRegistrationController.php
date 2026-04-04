<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\ClassEnrollment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class QuickRegistrationController extends Controller
{
    /**
     * Register parent + multiple students in one transaction
     * Automatically links them, enrolls students in classes,
     * generates activation tokens, and sends activation emails
     */
    public function registerFamily(Request $request)
    {
        try {
            $validated = $request->validate([
                // Parent data
                'parent_name'               => 'required|string|max:255',
                'parent_email'              => 'required|email|unique:users,email',
                'parent_personal_email'     => 'nullable|email',
                'parent_phone'              => 'nullable|string|max:20',
                'relationship'              => 'required|in:father,mother,guardian,other',

                // Students data
                'students'                  => 'required|array|min:1|max:10',
                'students.*.name'           => 'required|string|max:255',
                'students.*.email'          => 'nullable|email|unique:users,email',
                'students.*.personal_email' => 'nullable|email',
                'students.*.grade_level'    => 'required|integer|min:1|max:12',
                'students.*.date_of_birth'  => 'nullable|date',
                'students.*.gender'         => 'nullable|in:male,female',
            ]);

            $parentRole  = Role::where('slug', 'parent')->first();
            $studentRole = Role::where('slug', 'student')->first();

            if (!$parentRole || !$studentRole) {
                return response()->json([
                    'success' => false,
                    'message' => 'Parent or Student role not found in system.',
                ], 500);
            }

            DB::beginTransaction();

            try {
                // ── 1. Create Parent Account ──────────────────────────────
                $parent = User::create([
                    'name'      => $validated['parent_name'],
                    'email'     => $validated['parent_email'],
                    'phone'     => $validated['parent_phone'],
                    'password'  => Hash::make(Str::random(16)),
                    'is_active' => false,
                ]);

                $parent->roles()->attach($parentRole->id);
                $parentToken         = $parent->generateRegistrationToken();
                $parentActivationUrl = $parent->getRegistrationUrl();

                $createdStudents             = [];
                $studentActivationLinks      = [];
                $childrenForParentActivation = [];

                // ── 2. Create Student Accounts ────────────────────────────
                foreach ($validated['students'] as $studentData) {
                    $studentEmail = !empty($studentData['email'])
                        ? $studentData['email']
                        : $this->generateStudentEmail($studentData['name']);

                    $student = User::create([
                        'name'          => $studentData['name'],
                        'email'         => $studentEmail,
                        'grade_level'   => $studentData['grade_level'],
                        'date_of_birth' => $studentData['date_of_birth'] ?? null,
                        'gender'        => $studentData['gender'] ?? null,
                        'password'      => Hash::make(Str::random(16)),
                        'is_active'     => false,
                    ]);

                    $student->roles()->attach($studentRole->id);

                    // Link to parent
                    $parent->children()->attach($student->id, [
                        'relationship' => $validated['relationship'],
                    ]);

                    // Auto-enroll
                    $enrollment   = $this->autoEnrollStudent($student);
                    $enrolledClass = $enrollment ? $enrollment->schoolClass->name : 'No class available';

                    // ── 3. Handle activation by grade ──────────────────────
                    if ($student->grade_level >= 6) {
                        $studentToken = $student->generateRegistrationToken();
                        $studentUrl   = $student->getRegistrationUrl();

                        $studentActivationLinks[] = [
                            'student_id'   => $student->id,
                            'student_name' => $student->name,
                            'email'        => $student->email,
                            'grade_level'  => $student->grade_level,
                            'url'          => $studentUrl,
                            'class'        => $enrolledClass,
                        ];

                        $createdStudents[] = [
                            'id'                         => $student->id,
                            'name'                       => $student->name,
                            'email'                      => $student->email,
                            'grade_level'                => $student->grade_level,
                            'class'                      => $enrolledClass,
                            'requires_parent_activation' => false,
                        ];

                        // Send activation email to Grade 6+ student personal email
                        $personalEmail = $studentData['personal_email'] ?? null;
                        if ($personalEmail) {
                            $this->sendActivationEmail(
                                $personalEmail,
                                $student->name,
                                $student->email,
                                $studentUrl,
                                'student'
                            );
                        }

                    } else {
                        // Grade 1-5: parent activates
                        $childrenForParentActivation[] = [
                            'student_id'  => $student->id,
                            'name'        => $student->name,
                            'email'       => $student->email,
                            'grade_level' => $student->grade_level,
                            'class'       => $enrolledClass,
                        ];

                        $createdStudents[] = [
                            'id'                         => $student->id,
                            'name'                       => $student->name,
                            'email'                      => $student->email,
                            'grade_level'                => $student->grade_level,
                            'class'                      => $enrolledClass,
                            'requires_parent_activation' => true,
                        ];
                    }
                }

                // Store Grade 1-5 children in cache for parent activation
                if (!empty($childrenForParentActivation)) {
                    Cache::put(
                        'parent_children_' . $parent->id,
                        $childrenForParentActivation,
                        now()->addDays(14)
                    );
                }

                DB::commit();

                // ── 4. Send parent activation email ──────────────────────
                $parentPersonalEmail = $validated['parent_personal_email'] ?? null;
                if ($parentPersonalEmail) {
                    $this->sendActivationEmail(
                        $parentPersonalEmail,
                        $parent->name,
                        $parent->email,
                        $parentActivationUrl,
                        'parent',
                        $childrenForParentActivation
                    );
                }

                Log::info('Family registered successfully', [
                    'parent_id'      => $parent->id,
                    'students_count' => count($createdStudents),
                    'grade_6_plus'   => count($studentActivationLinks),
                    'grade_1_5'      => count($childrenForParentActivation),
                    'email_sent'     => !empty($parentPersonalEmail),
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Family registered successfully!',
                    'data'    => [
                        'parent' => [
                            'id'             => $parent->id,
                            'name'           => $parent->name,
                            'email'          => $parent->email,
                            'activation_url' => $parentActivationUrl,
                        ],
                        'students'                       => $createdStudents,
                        'student_activation_links'       => $studentActivationLinks,
                        'children_for_parent_activation' => $childrenForParentActivation,
                        'relationship'                   => $validated['relationship'],
                        'email_sent'                     => !empty($parentPersonalEmail),
                    ],
                ], 201);

            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors'  => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Family registration failed:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to register family: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Send activation email to parent or student
     */
    private function sendActivationEmail(
        string $toEmail,
        string $toName,
        string $schoolEmail,
        string $activationUrl,
        string $userType = 'parent',
        array $children = []
    ): void {
        try {
            Mail::send([], [], function ($message) use (
                $toEmail, $toName, $schoolEmail, $activationUrl, $userType, $children
            ) {
                $message->to($toEmail, $toName)
                        ->subject('Activate Your School Account');

                // Build email body
                $childrenHtml = '';
                if ($userType === 'parent' && !empty($children)) {
                    $childrenHtml .= '<p style="margin:16px 0;color:#374151;">Your children\'s school emails:</p>';
                    $childrenHtml .= '<ul style="margin:8px 0;padding-left:20px;color:#374151;">';
                    foreach ($children as $child) {
                        $childrenHtml .= '<li style="margin:4px 0;"><strong>' . htmlspecialchars($child['name']) . '</strong> (Grade ' . $child['grade_level'] . ') — ' . htmlspecialchars($child['email']) . '</li>';
                    }
                    $childrenHtml .= '</ul>';
                    $childrenHtml .= '<p style="margin:8px 0;color:#6b7280;font-size:14px;">You will set passwords for your children during activation.</p>';
                }

                $roleLabel = $userType === 'parent' ? 'Parent' : 'Student';

                $html = '
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"></head>
<body style="margin:0;padding:0;background-color:#f5f7fa;font-family:Arial,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background-color:#f5f7fa;padding:40px 0;">
    <tr>
      <td align="center">
        <table width="600" cellpadding="0" cellspacing="0" style="background-color:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.08);">

          <!-- Header -->
          <tr>
            <td style="background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);padding:40px;text-align:center;">
              <h1 style="margin:0;color:#ffffff;font-size:28px;font-weight:bold;">School Management System</h1>
              <p style="margin:8px 0 0;color:rgba(255,255,255,0.9);font-size:16px;">Account Activation</p>
            </td>
          </tr>

          <!-- Body -->
          <tr>
            <td style="padding:40px;">
              <p style="margin:0 0 16px;color:#374151;font-size:16px;">Hello, <strong>' . htmlspecialchars($toName) . '</strong></p>
              <p style="margin:0 0 16px;color:#374151;font-size:15px;">Your <strong>' . $roleLabel . '</strong> account has been created in the School Management System.</p>

              <table width="100%" cellpadding="0" cellspacing="0" style="background:#f9fafb;border-radius:8px;padding:16px;margin:0 0 24px;">
                <tr>
                  <td>
                    <p style="margin:0 0 8px;color:#6b7280;font-size:13px;">Your School Email</p>
                    <p style="margin:0;color:#374151;font-size:15px;font-weight:bold;">' . htmlspecialchars($schoolEmail) . '</p>
                  </td>
                </tr>
              </table>

              ' . $childrenHtml . '

              <p style="margin:0 0 24px;color:#374151;font-size:15px;">Click the button below to activate your account and set your password:</p>

              <table width="100%" cellpadding="0" cellspacing="0">
                <tr>
                  <td align="center">
                    <a href="' . $activationUrl . '"
                       style="display:inline-block;background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);color:#ffffff;text-decoration:none;padding:14px 40px;border-radius:8px;font-size:16px;font-weight:bold;">
                      Activate My Account
                    </a>
                  </td>
                </tr>
              </table>

              <p style="margin:24px 0 8px;color:#6b7280;font-size:13px;">Or copy and paste this link in your browser:</p>
              <p style="margin:0;word-break:break-all;color:#667eea;font-size:13px;">' . $activationUrl . '</p>

              <hr style="margin:32px 0;border:none;border-top:1px solid #e5e7eb;">

              <p style="margin:0;color:#9ca3af;font-size:13px;">This link expires in 14 days. If you did not expect this email, please ignore it or contact school administration.</p>
            </td>
          </tr>

          <!-- Footer -->
          <tr>
            <td style="background:#f9fafb;padding:24px;text-align:center;">
              <p style="margin:0;color:#9ca3af;font-size:13px;">School Management System &mdash; Automated Email</p>
            </td>
          </tr>

        </table>
      </td>
    </tr>
  </table>
</body>
</html>';

                $message->html($html);
            });

            Log::info('Activation email sent successfully', [
                'to'        => $toEmail,
                'user_type' => $userType,
            ]);

        } catch (\Exception $e) {
            // Log the error but don't fail the registration
            Log::error('Failed to send activation email', [
                'to'    => $toEmail,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Generate student email from name
     */
    private function generateStudentEmail($name)
    {
        $emailName = strtolower(str_replace(' ', '.', trim($name)));
        $emailName = preg_replace('/[^a-z0-9.]/', '', $emailName);

        $baseEmail = $emailName . '@school.com';
        $email     = $baseEmail;
        $counter   = 1;

        while (User::where('email', $email)->exists()) {
            $email = str_replace('@school.com', '', $emailName) . $counter . '@school.com';
            $counter++;
        }

        return $email;
    }

    /**
     * Auto-enroll student in appropriate class
     */
    private function autoEnrollStudent($student)
    {
        try {
            $class = SchoolClass::where('grade_level', $student->grade_level)
                ->where('is_active', true)
                ->whereColumn('current_enrollment', '<', 'capacity')
                ->orderBy('section')
                ->first();

            if (!$class) {
                Log::warning('No available class for student', [
                    'student_id'  => $student->id,
                    'grade_level' => $student->grade_level,
                ]);
                return null;
            }

            $existingEnrollment = ClassEnrollment::where('student_id', $student->id)
                ->where('class_id', $class->id)
                ->first();

            if ($existingEnrollment) {
                return $existingEnrollment;
            }

            $enrollment = ClassEnrollment::create([
                'class_id'        => $class->id,
                'student_id'      => $student->id,
                'enrollment_date' => now(),
                'status'          => 'active',
            ]);

            $class->increment('current_enrollment');

            return $enrollment;

        } catch (\Exception $e) {
            Log::error('Auto-enrollment failed', [
                'student_id' => $student->id,
                'error'      => $e->getMessage(),
            ]);
            return null;
        }
    }
}