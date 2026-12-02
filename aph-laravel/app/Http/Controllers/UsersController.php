<?php

namespace App\Http\Controllers;

use App\Rules\InstitutionalEmail;
use App\Security\PasswordPolicy;
use App\Security\Security;
use App\Services\AccountInvitations;
use App\Services\Accounts\AccountGuard;
use App\Services\Accounts\AccountStateChange;
use App\Services\Accounts\AccountUpdate;
use App\Services\PendingAccounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UsersController extends Controller
{
    public function index(Request $r)
    {
        $q = DB::table('accounts');
        $state = $r->query('state', '');
        if ($state === 'active') {
            $q->where('active', true);
        } elseif ($state === 'inactive') {
            $q->where('active', false);
        } elseif ($state === 'pending') {
            $q->whereNull('email_verified_at')->where('legacy_access', false);
        }
        if ($r->filled('province')) {
            $q->where('province', $r->query('province'));
        }
        if ($r->filled('q')) {
            $term = mb_substr((string) $r->query('q'), 0, 100);
            $q->where(fn ($q) => $q->where('username', 'like', '%'.$term.'%')->orWhere('name', 'like', '%'.$term.'%')->orWhere('email', 'like', '%'.$term.'%'));
        }

        return view('users.index', ['users' => $q->orderBy('name')->paginate(30)->withQueryString(), 'provinces' => $this->provinces(), 'requests' => DB::table('registration_requests')->where('status', 'pending')->orderBy('created_at')->get(), 'totals' => ['active' => DB::table('accounts')->where('active', true)->count(), 'inactive' => DB::table('accounts')->where('active', false)->count()]]);
    }

    private function provinces()
    {
        return json_decode(file_get_contents(base_path('legacy/provincias.json')), true);
    }

    public function store(Request $r)
    {
        $r->merge(['username' => strtolower(trim((string) $r->input('username'))), 'email' => strtolower(trim((string) $r->input('email')))]);
        $v = $this->validateOrRedirect($r, '/users', ['username' => ['required', 'regex:/\A[a-z0-9][a-z0-9._-]{2,39}\z/', 'unique:accounts,username'], 'name' => 'required|string|max:200', 'email' => ['required', 'max:254', new InstitutionalEmail, 'unique:accounts,email'], 'province' => ['required', Rule::in(array_keys($this->provinces()))]]);
        $id = PendingAccounts::create($v);
        Security::event('account_created', null, 'account:'.$id);

        return redirect('/users')->with('notice', 'Cuenta creada pendiente de activación. El envío de correo se habilitará al configurar el servicio institucional.');
    }

    public function update(Request $r, int $id)
    {
        if ($r->input('action') === 'edit') {
            $r->merge(['edit_user_id' => (string) $id]);
        }
        try {
            return $this->applyUpdate($r, $id);
        } catch (ValidationException $error) {
            $error->redirectTo(route('users.index'));
            throw $error;
        }
    }

    /**
     * Valida y delega: permisos en AccountGuard, cambios en AccountStateChange / AccountUpdate y cierre de sesiones
     * en SessionRevocation. Aquí solo queda refrescar la sesión propia si la cuenta editada es la actual.
     */
    private function applyUpdate(Request $r, int $id)
    {
        $account = DB::table('accounts')->find($id);
        abort_unless($account, 404);
        $action = $r->input('action');
        if ($action === 'state') {
            $result = app(AccountStateChange::class)->apply($account, (bool) $r->validate(['active' => 'required|boolean'])['active'], $r->user()->id);
            if (isset($result['error'])) {
                return redirect()->route('users.index')->withErrors(['active' => $result['error']]);
            }
            if (isset($result['notice'])) {
                return redirect()->route('users.index')->with('notice', $result['notice']);
            }
        } elseif ($action === 'edit') {
            $awaitingVerification = app(AccountUpdate::class)->apply($id, $this->validatedEdit($r, $account));
        } else {
            abort(422);
        }

        if ((string) $id === (string) Auth::id()) {
            $fresh = Auth::getProvider()->retrieveById((string) $id);
            if (! $fresh) {
                return Security::logout($r, 'account_requires_activation');
            }
            Auth::setUser($fresh);
            $r->session()->regenerate(true);
            $r->session()->put('credential', Security::stamp($fresh));
        }

        return redirect()->route('users.index')->with('notice', ! empty($awaitingVerification)
            ? 'Usuario actualizado. La cuenta quedó inactiva hasta verificar el nuevo correo: usa «Reenviar activación».'
            : 'Usuario actualizado correctamente. Se revocaron las otras sesiones de la cuenta.');
    }

    /**
     * @return array{name: string, first_name: string, last_name: ?string, email: ?string, role: string, province: ?string, password?: string}
     */
    private function validatedEdit(Request $r, object $account): array
    {
        $email = strtolower(trim((string) $r->input('email')));
        $r->merge(['email' => $email ?: null]);
        $v = $r->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'nullable|string|max:100',
            'email' => [$account->legacy_access ? 'nullable' : 'required', 'max:254', new InstitutionalEmail, Rule::unique('accounts', 'email')->ignore($account->id)],
            'password' => ['nullable', 'string', function ($attribute, $value, $fail) {
                if ($error = PasswordPolicy::error($value)) {
                    $fail($error);
                }
            }],
            'role' => ['required', Rule::in(['technician', 'superadmin'])],
            'province' => ['required_if:role,technician', 'nullable', Rule::in(array_keys($this->provinces()))],
        ]);
        app(AccountGuard::class)->ensureNotSelfDemotion((int) $account->id, $r->user()->id, $v['role']);
        $v['name'] = trim($v['first_name'].' '.($v['last_name'] ?? ''));
        if (mb_strlen($v['name']) > 200) {
            throw ValidationException::withMessages(['first_name' => 'El nombre completo admite hasta 200 caracteres.']);
        }
        $v['province'] = $v['role'] === 'superadmin' ? null : $v['province'];
        if (! empty($v['password'])) {
            $v['password'] = Hash::make($v['password']);
        } else {
            unset($v['password']);
        }
        $v['email'] ??= null;

        return $v;
    }

    public function invite(Request $r, int $id)
    {
        return app(AccountInvitations::class)->send($r, $id);
    }
}
