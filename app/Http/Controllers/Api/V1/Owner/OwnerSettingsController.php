<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\SchoolHoliday;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class OwnerSettingsController extends Controller
{
    use ApiResponse, ResolvesSchool;

    /**
     * Default weekly working days configuration.
     *
     * @return array<int, array<string, mixed>>
     */
    private function defaultWorkingDays(): array
    {
        return [
            ['day' => 'Saturday', 'dayBn' => 'শনিবার', 'isWorking' => true, 'startTime' => '08:00', 'endTime' => '14:00'],
            ['day' => 'Sunday', 'dayBn' => 'রবিবার', 'isWorking' => true, 'startTime' => '08:00', 'endTime' => '14:00'],
            ['day' => 'Monday', 'dayBn' => 'সোমবার', 'isWorking' => true, 'startTime' => '08:00', 'endTime' => '14:00'],
            ['day' => 'Tuesday', 'dayBn' => 'মঙ্গলবার', 'isWorking' => true, 'startTime' => '08:00', 'endTime' => '14:00'],
            ['day' => 'Wednesday', 'dayBn' => 'বুধবার', 'isWorking' => true, 'startTime' => '08:00', 'endTime' => '14:00'],
            ['day' => 'Thursday', 'dayBn' => 'বৃহস্পতিবার', 'isWorking' => true, 'startTime' => '08:00', 'endTime' => '13:30'],
            ['day' => 'Friday', 'dayBn' => 'শুক্রবার', 'isWorking' => false, 'startTime' => '08:00', 'endTime' => '12:00'],
        ];
    }

    /**
     * Format a SchoolHoliday model for JSON response.
     *
     * @return array<string, mixed>
     */
    private function formatHoliday(SchoolHoliday $holiday): array
    {
        return [
            'id' => (string) $holiday->id,
            'academicYear' => $holiday->academic_year ?? ($holiday->start_date?->format('Y') ?? date('Y')),
            'name' => $holiday->name,
            'nameBn' => $holiday->name_bn ?? $holiday->name,
            'startDate' => $holiday->start_date?->format('Y-m-d'),
            'endDate' => $holiday->end_date?->format('Y-m-d'),
            'days' => $holiday->days,
            'type' => $holiday->type,
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $school = School::findOrFail($this->schoolId($request));
        $user = $request->user();
        $currentTokenId = $user->currentAccessToken()?->id;

        $holidays = SchoolHoliday::where('school_id', $school->id)
            ->orderBy('start_date')
            ->get()
            ->map(fn (SchoolHoliday $h): array => $this->formatHoliday($h))
            ->all();

        $activeSessions = $user->tokens()
            ->latest('last_used_at')
            ->get()
            ->map(fn ($token): array => [
                'id' => (string) $token->id,
                'name' => $token->name,
                'isCurrent' => $token->id === $currentTokenId,
                'lastUsedAt' => $token->last_used_at?->toISOString(),
                'createdAt' => $token->created_at?->toISOString(),
            ])
            ->all();

        return $this->success([
            'schoolProfile' => $this->formatSchoolProfile($school, $request),
            'workingDays' => $school->working_days ?? [],
            'holidays' => $holidays,
            'personalProfile' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone ?? '',
                'avatarUrl' => $user->avatar_url ?? '',
                'role' => $user->role,
                'permissions' => $user->permissions ?? ['*'],
            ],
            'activeSessions' => $activeSessions,
        ], 'Owner settings retrieved');
    }

    /**
     * Save a base64 data URI image to public storage and return its /storage path.
     */
    private function storeBase64Logo(string $dataUri): ?string
    {
        if (! preg_match('/^data:image\/([a-zA-Z0-9+.-]+);base64,(.+)$/s', $dataUri, $matches)) {
            return null;
        }

        $binary = base64_decode($matches[2], true);
        if ($binary === false) {
            return null;
        }

        $extMap = [
            'jpeg' => 'jpg',
            'jpg' => 'jpg',
            'png' => 'png',
            'webp' => 'webp',
            'gif' => 'gif',
            'svg+xml' => 'svg',
        ];
        $rawExt = strtolower($matches[1]);
        $ext = $extMap[$rawExt] ?? 'png';

        $path = 'school-logos/'.uniqid('logo_', true).'.'.$ext;
        Storage::disk('public')->put($path, $binary);

        return '/storage/'.$path;
    }

    /**
     * Resolve a stored logo path or URL to a full URL.
     */
    private function resolveLogoUrl(?string $logoUrl, Request $request, ?School $school = null): ?string
    {
        if (! $logoUrl) {
            return null;
        }

        if (str_starts_with($logoUrl, 'data:image/')) {
            $storedPath = $this->storeBase64Logo($logoUrl);
            if ($storedPath) {
                if ($school) {
                    $branding = $school->branding ?? [];
                    $branding['logoUrl'] = $storedPath;
                    $school->update(['branding' => $branding]);
                }
                $logoUrl = $storedPath;
            }
        }

        if (str_starts_with($logoUrl, 'http://') || str_starts_with($logoUrl, 'https://')) {
            return $logoUrl;
        }

        return $request->getSchemeAndHttpHost().'/'.ltrim($logoUrl, '/');
    }

    /**
     * Format school profile payload for JSON responses.
     *
     * @return array<string, mixed>
     */
    private function formatSchoolProfile(School $school, Request $request): array
    {
        return [
            'nameEn' => $school->name,
            'nameBn' => $school->name_bn ?? '',
            'eiin' => $school->eiin_number ?? '',
            'schoolCode' => $school->code,
            'establishedYear' => $school->established_year ?? '',
            'educationBoard' => $school->board ?? '',
            'institutionType' => $school->institution_type ?? '',
            'division' => $school->division ?? '',
            'district' => $school->district ?? '',
            'upazila' => $school->upazila ?? '',
            'postCode' => $school->post_code ?? '',
            'address' => $school->address ?? '',
            'primaryPhone' => $school->phone,
            'hotlinePhone' => $school->hotline_phone ?? '',
            'officialEmail' => $school->email,
            'websiteUrl' => $school->website_url ?? '',
            'logoUrl' => $this->resolveLogoUrl($school->branding['logoUrl'] ?? null, $request, $school),
        ];
    }

    public function updateSchoolProfile(Request $request): JsonResponse
    {
        $school = School::findOrFail($this->schoolId($request));

        $validated = $request->validate([
            'nameEn' => ['sometimes', 'string', 'max:255'],
            'nameBn' => ['sometimes', 'nullable', 'string', 'max:255'],
            'eiin' => ['sometimes', 'nullable', 'string', 'max:50'],
            'schoolCode' => ['sometimes', 'string', 'max:50'],
            'establishedYear' => ['sometimes', 'nullable', 'string', 'max:10'],
            'educationBoard' => ['sometimes', 'nullable', 'string', 'max:100'],
            'institutionType' => ['sometimes', 'nullable', 'string', 'max:150'],
            'division' => ['sometimes', 'nullable', 'string', 'max:100'],
            'district' => ['sometimes', 'nullable', 'string', 'max:100'],
            'upazila' => ['sometimes', 'nullable', 'string', 'max:100'],
            'postCode' => ['sometimes', 'nullable', 'string', 'max:20'],
            'address' => ['sometimes', 'nullable', 'string'],
            'primaryPhone' => ['sometimes', 'string', 'max:30'],
            'hotlinePhone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'officialEmail' => ['sometimes', 'email', 'max:255'],
            'websiteUrl' => ['sometimes', 'nullable', 'string', 'max:255'],
            'logoUrl' => ['sometimes', 'nullable', 'string'],
            'logo' => ['sometimes', 'image', 'max:2048'],
        ]);

        $branding = $school->branding ?? [];
        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('school-logos', 'public');
            $branding['logoUrl'] = '/storage/'.$path;
        } elseif (array_key_exists('logoUrl', $validated)) {
            $incomingLogo = $validated['logoUrl'];
            if ($incomingLogo && str_starts_with($incomingLogo, 'data:image/')) {
                $branding['logoUrl'] = $this->storeBase64Logo($incomingLogo);
            } else {
                $branding['logoUrl'] = $incomingLogo;
            }
        }

        $school->update([
            'name' => $validated['nameEn'] ?? $school->name,
            'name_bn' => array_key_exists('nameBn', $validated) ? $validated['nameBn'] : $school->name_bn,
            'eiin_number' => array_key_exists('eiin', $validated) ? $validated['eiin'] : $school->eiin_number,
            'code' => $validated['schoolCode'] ?? $school->code,
            'established_year' => array_key_exists('establishedYear', $validated) ? $validated['establishedYear'] : $school->established_year,
            'board' => array_key_exists('educationBoard', $validated) ? $validated['educationBoard'] : $school->board,
            'institution_type' => array_key_exists('institutionType', $validated) ? $validated['institutionType'] : $school->institution_type,
            'division' => array_key_exists('division', $validated) ? $validated['division'] : $school->division,
            'district' => array_key_exists('district', $validated) ? $validated['district'] : $school->district,
            'upazila' => array_key_exists('upazila', $validated) ? $validated['upazila'] : $school->upazila,
            'post_code' => array_key_exists('postCode', $validated) ? $validated['postCode'] : $school->post_code,
            'address' => array_key_exists('address', $validated) ? $validated['address'] : $school->address,
            'phone' => $validated['primaryPhone'] ?? $school->phone,
            'hotline_phone' => array_key_exists('hotlinePhone', $validated) ? $validated['hotlinePhone'] : $school->hotline_phone,
            'email' => $validated['officialEmail'] ?? $school->email,
            'website_url' => array_key_exists('websiteUrl', $validated) ? $validated['websiteUrl'] : $school->website_url,
            'branding' => $branding,
        ]);

        return $this->success($this->formatSchoolProfile($school, $request), 'School profile updated successfully');
    }

    public function updateWorkingDays(Request $request): JsonResponse
    {
        $school = School::findOrFail($this->schoolId($request));

        $validated = $request->validate([
            'workingDays' => ['required', 'array', 'min:1'],
            'workingDays.*.day' => ['required', 'string'],
            'workingDays.*.dayBn' => ['nullable', 'string'],
            'workingDays.*.isWorking' => ['required', 'boolean'],
            'workingDays.*.startTime' => ['required', 'string'],
            'workingDays.*.endTime' => ['required', 'string'],
        ]);

        $school->update([
            'working_days' => $validated['workingDays'],
        ]);

        return $this->success(
            $school->working_days ?? $this->defaultWorkingDays(),
            'Working days and shift hours updated successfully'
        );
    }

    public function syncHolidays(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $validated = $request->validate([
            'holidays' => ['required', 'array'],
            'holidays.*.name' => ['required', 'string', 'max:255'],
            'holidays.*.nameBn' => ['nullable', 'string', 'max:255'],
            'holidays.*.startDate' => ['required', 'date'],
            'holidays.*.endDate' => ['nullable', 'date'],
            'holidays.*.type' => ['required', 'in:National,Religious,Vacation,Institutional'],
        ]);

        $saved = DB::transaction(function () use ($schoolId, $validated): array {
            SchoolHoliday::where('school_id', $schoolId)->delete();

            $items = [];
            foreach ($validated['holidays'] as $h) {
                $start = Carbon::parse($h['startDate']);
                $end = ! empty($h['endDate']) ? Carbon::parse($h['endDate']) : $start;
                if ($end->lt($start)) {
                    $end = $start;
                }

                $holiday = SchoolHoliday::create([
                    'school_id' => $schoolId,
                    'academic_year' => $h['academicYear'] ?? $start->format('Y'),
                    'name' => $h['name'],
                    'name_bn' => $h['nameBn'] ?? $h['name'],
                    'start_date' => $start->toDateString(),
                    'end_date' => $end->toDateString(),
                    'days' => (int) $start->diffInDays($end) + 1,
                    'type' => $h['type'],
                ]);

                $items[] = $this->formatHoliday($holiday);
            }

            return $items;
        });

        return $this->success($saved, 'Academic holidays updated successfully');
    }

    public function updateSchool(Request $request): JsonResponse
    {
        $school = School::findOrFail($this->schoolId($request));

        $validated = $request->validate([
            'schoolProfile' => ['sometimes', 'array'],
            'schoolProfile.nameEn' => ['sometimes', 'string', 'max:255'],
            'schoolProfile.nameBn' => ['sometimes', 'nullable', 'string', 'max:255'],
            'schoolProfile.eiin' => ['sometimes', 'nullable', 'string', 'max:50'],
            'schoolProfile.schoolCode' => ['sometimes', 'string', 'max:50'],
            'schoolProfile.establishedYear' => ['sometimes', 'nullable', 'string', 'max:10'],
            'schoolProfile.educationBoard' => ['sometimes', 'nullable', 'string', 'max:100'],
            'schoolProfile.institutionType' => ['sometimes', 'nullable', 'string', 'max:150'],
            'schoolProfile.division' => ['sometimes', 'nullable', 'string', 'max:100'],
            'schoolProfile.district' => ['sometimes', 'nullable', 'string', 'max:100'],
            'schoolProfile.upazila' => ['sometimes', 'nullable', 'string', 'max:100'],
            'schoolProfile.postCode' => ['sometimes', 'nullable', 'string', 'max:20'],
            'schoolProfile.address' => ['sometimes', 'nullable', 'string'],
            'schoolProfile.primaryPhone' => ['sometimes', 'string', 'max:30'],
            'schoolProfile.hotlinePhone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'schoolProfile.officialEmail' => ['sometimes', 'email', 'max:255'],
            'schoolProfile.websiteUrl' => ['sometimes', 'nullable', 'string', 'max:255'],
            'schoolProfile.logoUrl' => ['sometimes', 'nullable', 'string', 'max:500'],
            'workingDays' => ['sometimes', 'array'],
            'workingDays.*.day' => ['required_with:workingDays', 'string'],
            'workingDays.*.dayBn' => ['nullable', 'string'],
            'workingDays.*.isWorking' => ['required_with:workingDays', 'boolean'],
            'workingDays.*.startTime' => ['required_with:workingDays', 'string'],
            'workingDays.*.endTime' => ['required_with:workingDays', 'string'],
        ]);

        $profile = $validated['schoolProfile'] ?? [];
        $branding = $school->branding ?? [];
        if (array_key_exists('logoUrl', $profile)) {
            $branding['logoUrl'] = $profile['logoUrl'];
        }

        $school->update([
            'name' => $profile['nameEn'] ?? $school->name,
            'name_bn' => array_key_exists('nameBn', $profile) ? $profile['nameBn'] : $school->name_bn,
            'eiin_number' => array_key_exists('eiin', $profile) ? $profile['eiin'] : $school->eiin_number,
            'code' => $profile['schoolCode'] ?? $school->code,
            'established_year' => array_key_exists('establishedYear', $profile) ? $profile['establishedYear'] : $school->established_year,
            'board' => array_key_exists('educationBoard', $profile) ? $profile['educationBoard'] : $school->board,
            'institution_type' => array_key_exists('institutionType', $profile) ? $profile['institutionType'] : $school->institution_type,
            'division' => array_key_exists('division', $profile) ? $profile['division'] : $school->division,
            'district' => array_key_exists('district', $profile) ? $profile['district'] : $school->district,
            'upazila' => array_key_exists('upazila', $profile) ? $profile['upazila'] : $school->upazila,
            'post_code' => array_key_exists('postCode', $profile) ? $profile['postCode'] : $school->post_code,
            'address' => array_key_exists('address', $profile) ? $profile['address'] : $school->address,
            'phone' => $profile['primaryPhone'] ?? $school->phone,
            'hotline_phone' => array_key_exists('hotlinePhone', $profile) ? $profile['hotlinePhone'] : $school->hotline_phone,
            'email' => $profile['officialEmail'] ?? $school->email,
            'website_url' => array_key_exists('websiteUrl', $profile) ? $profile['websiteUrl'] : $school->website_url,
            'branding' => $branding,
            'working_days' => $validated['workingDays'] ?? $school->working_days,
        ]);

        return $this->success([
            'schoolProfile' => $this->formatSchoolProfile($school, $request),
            'workingDays' => $school->working_days ?? [],
        ], 'School settings updated successfully');
    }

    public function storeHoliday(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'academicYear' => ['nullable', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'nameBn' => ['nullable', 'string', 'max:255'],
            'startDate' => ['required', 'date'],
            'endDate' => ['nullable', 'date', 'after_or_equal:startDate'],
            'type' => ['required', 'in:National,Religious,Vacation,Institutional'],
        ]);

        $start = Carbon::parse($validated['startDate']);
        $end = ! empty($validated['endDate']) ? Carbon::parse($validated['endDate']) : $start;
        $days = (int) $start->diffInDays($end) + 1;

        $holiday = SchoolHoliday::create([
            'school_id' => $this->schoolId($request),
            'academic_year' => $validated['academicYear'] ?? $start->format('Y'),
            'name' => $validated['name'],
            'name_bn' => $validated['nameBn'] ?? $validated['name'],
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'days' => $days,
            'type' => $validated['type'],
        ]);

        return $this->success($this->formatHoliday($holiday), 'Holiday added successfully', 201);
    }

    public function destroyHoliday(Request $request, SchoolHoliday $holiday): JsonResponse
    {
        abort_if($holiday->school_id !== $this->schoolId($request), 404);
        $holiday->delete();

        return $this->success(null, 'Holiday removed successfully');
    }

    public function updatePersonal(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', "unique:users,email,{$user->id}"],
            'phone' => ['nullable', 'string', 'max:30'],
            'avatarUrl' => ['nullable', 'string', 'max:500'],
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? $user->phone,
            'avatar_url' => array_key_exists('avatarUrl', $validated) ? $validated['avatarUrl'] : $user->avatar_url,
        ]);

        return $this->success([
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone ?? '',
            'avatarUrl' => $user->avatar_url ?? '',
            'role' => $user->role,
            'permissions' => $user->permissions ?? ['*'],
        ], 'Personal profile updated successfully');
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'currentPassword' => ['required', 'string'],
            'newPassword' => ['required', 'string', 'min:8'],
            'confirmPassword' => ['required', 'same:newPassword'],
        ]);

        if (! Hash::check($validated['currentPassword'], $user->password)) {
            return $this->error('Current password is incorrect.', 422, [
                'currentPassword' => ['The provided current password does not match our records.'],
            ], 'INVALID_CURRENT_PASSWORD');
        }

        $user->update([
            'password' => $validated['newPassword'],
        ]);

        $currentTokenId = $user->currentAccessToken()?->id;
        if ($currentTokenId) {
            $user->tokens()->where('id', '!=', $currentTokenId)->delete();
        }

        return $this->success(null, 'Password updated successfully');
    }

    public function revokeSession(Request $request, int $tokenId): JsonResponse
    {
        $user = $request->user();
        $token = $user->tokens()->where('id', $tokenId)->first();

        if (! $token) {
            return $this->error('Session not found.', 404, null, 'NOT_FOUND');
        }

        $token->delete();

        return $this->success(null, 'Session revoked successfully');
    }
}
