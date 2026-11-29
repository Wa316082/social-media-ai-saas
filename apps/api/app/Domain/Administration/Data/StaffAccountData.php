<?php
namespace App\Domain\Administration\Data;

use App\Enums\PlatformPermission;
use App\Enums\PlatformRole;
use App\Enums\PlatformStaffStatus;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class StaffAccountData
{
    public function __construct(
        public string $name,
        public ?string $email,
        public PlatformRole $role,
        public PlatformStaffStatus $status,
        public array $permissions,
    ) {}

    public static function fromArray(array $input, bool $creating): self
    {
        $allowed = ['name', 'role', 'status', 'permissions'];
        if ($creating) { $allowed[] = 'email'; }
        $extra = array_diff(array_keys($input), $allowed);
        if ($extra) {
            throw ValidationException::withMessages(['payload' => 'Unsupported keys: ' . implode(', ', $extra)]);
        }
        $roles = [PlatformRole::Custom->value, PlatformRole::Operations->value,
                  PlatformRole::Support->value, PlatformRole::Finance->value];
        $permissions = array_values(array_map(
            fn (PlatformPermission $case) => $case->value,
            array_filter(PlatformPermission::cases(), fn (PlatformPermission $case) =>
                $case !== PlatformPermission::ManageStaff),
        ));
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => $creating ? ['required', 'email:rfc', 'max:255', Rule::unique('users','email')] : ['prohibited'],
            'role' => ['required', Rule::in($roles)],
            'status' => ['required', Rule::enum(PlatformStaffStatus::class)],
            'permissions' => ['present', 'array', 'max:100'],
            'permissions.*' => ['string', 'distinct', Rule::in($permissions)],
        ])->validate();
        return new self(
            name: trim($validated['name']),
            email: $creating ? strtolower(trim($validated['email'])) : null,
            role: PlatformRole::from($validated['role']),
            status: PlatformStaffStatus::from($validated['status']),
            permissions: array_values($validated['permissions']),
        );
    }
}
