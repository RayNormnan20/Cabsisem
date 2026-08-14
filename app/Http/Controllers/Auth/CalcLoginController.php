<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Ruta;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Carbon\Carbon;

class CalcLoginController extends Controller
{
    public function checkLoginExists(Request $request)
    {
        $login = $request->input('login');
        $exists = false;
        if ($login) {
            $exists = User::where('celular', $login)->orWhere('email', $login)->exists();
        }
        return response()->json(['exists' => $exists]);
    }
    public function authenticate(Request $request)
    {
        // Validar si necesita celular o solo contraseña
        $needsPhone = $this->needsPhoneValidation($request);

        if ($needsPhone) {
            // Validar celular y contraseña
            $request->validate([
                'login' => ['required', 'string'],
                'password' => ['required', 'string'],
            ]);

            $login = $request->input('login');
            $password = $request->input('password');

            // Determinar el campo correcto según el formato
            // Si contiene "@" asumimos email, si no, usamos "celular"
            $credentials = [
                (str_contains($login, '@') ? 'email' : 'celular') => $login,
                'password' => $password,
            ];

            if (Auth::attempt($credentials)) {
                // Actualizar el timestamp del último login con celular
                $user = Auth::user();
                $user->update(['last_phone_login' => now()]);

                // Almacenar el celular y fecha en sesión para logins posteriores del día
                if (!str_contains($login, '@')) {
                    $request->session()->put('daily_login_phone', $login);
                    $request->session()->put('daily_login_date', Carbon::today()->toDateString());
                }

                $request->session()->regenerate();

                // Inicializar ruta seleccionada en sesión tras autenticación
                $this->initializeSelectedRouteForUser($request, $user);
                // Limpiar el marcador de tipo de logout tras login exitoso
                $request->session()->forget('last_logout_type');
                $isMobile = $request->session()->get('is_mobile_device', false);
                if ($isMobile) {
                    $returnTo = $request->input('return_to');
                    if (!$returnTo) {
                        $returnTo = $request->session()->pull('return_to');
                    }
                    if ($returnTo && Str::startsWith($returnTo, '/') && !preg_match('/^https?:/i', $returnTo)) {
                        return redirect($returnTo);
                    }
                    return redirect()->intended('/');
                }
                return redirect()->route('filament.pages.dashboard');
            }

            return back()
                ->withErrors(['login' => 'Credenciales inválidas'])
                ->withInput(['login' => $login]);
        } else {
            // Solo validar contraseña
            $request->validate([
                'password' => ['required', 'string'],
            ]);

            $password = $request->input('password');

            // Validar contraseña SÓLO contra el usuario del celular guardado ese día.
            // Si la contraseña pertenece a OTRO usuario (Cristian, etc.), se rechaza.
            $user = $this->findUserByPassword($request, $password);

            if ($user) {
                Auth::login($user);
                $request->session()->regenerate();

                // Inicializar ruta seleccionada en sesión tras autenticación
                $this->initializeSelectedRouteForUser($request, $user);
                // Limpiar el marcador de tipo de logout tras login exitoso
                $request->session()->forget('last_logout_type');
                $isMobile = $request->session()->get('is_mobile_device', false);
                if ($isMobile) {
                    $returnTo = $request->input('return_to');
                    if (!$returnTo) {
                        $returnTo = $request->session()->pull('return_to');
                    }
                    if ($returnTo && Str::startsWith($returnTo, '/') && !preg_match('/^https?:/i', $returnTo)) {
                        return redirect($returnTo);
                    }
                    return redirect()->intended('/');
                }
                return redirect()->route('filament.pages.dashboard');
            }

            return back()
                ->withErrors(['password' => 'Contraseña incorrecta'])
                ->withInput();
        }
    }

    /**
     * Determinar si necesita validación de celular
     */
    private function needsPhoneValidation(Request $request): bool
    {
        // MODO SOLO CONTRASEÑA: si está activo en .env, no requiere celular
        // Mantiene el comportamiento original comentado más abajo.
        if (env('LOGIN_PASSWORD_ONLY')) {
            return false;
        }

        // Estado de login diario y tipo de último logout
        $storedPhone = $request->session()->get('daily_login_phone');
        $storedDate = $request->session()->get('daily_login_date');
        $lastLogoutType = $request->session()->get('last_logout_type'); // 'manual' | 'auto' | null
        $today = Carbon::today()->toDateString();

        // Primera vez del día: requiere celular + contraseña
        if (!$storedPhone || !$storedDate || $storedDate !== $today) {
            return true;
        }

        // Si el último cierre fue manual, exigir celular aunque sea el mismo día
        if ($lastLogoutType === 'manual') {
            return true;
        }

        // Logout automático dentro del mismo día: solo contraseña
        return false;
    }

    /**
     * Obtener usuario de la sesión o por celular almacenado
     */
    private function getUserFromSession(Request $request): ?User
    {
        // Intentar obtener el usuario del celular almacenado en sesión
        $storedPhone = $request->session()->get('daily_login_phone');
        if ($storedPhone) {
            return User::where('celular', $storedPhone)->first();
        }

        // Como fallback, intentar obtener el usuario de la sesión actual
        if (Auth::check()) {
            return Auth::user();
        }

        return null;
    }

    /**
     * Buscar el usuario por contraseña, PERO restringido al celular guardado en sesión.
     *
     * REGLA DE SEGURIDAD (fundamental):
     *   Si ya hay un daily_login_phone en sesión (celular del usuario que hizo
     *   login-normal esa mañana), la contraseña SÓLO se valida contra ESE usuario.
     *   Si la contraseña es de OTRO usuario (por más que coincida), NO se acepta
     *   y se retorna null (login rechazado como "contraseña incorrecta").
     *   Esto evita que dos cobradores compartan contraseña y se mezclen sesiones.
     */
    private function findUserByPassword(Request $request, string $password): ?User
    {
        $storedPhone = $request->session()->get('daily_login_phone');

        if ($storedPhone) {
            // 1) Identificar el usuario CORRECTO según el celular del día
            $expectedUser = User::where('celular', $storedPhone)->first();

            if (!$expectedUser) {
                // El celular almacenado ya no coincide con ningún usuario
                return null;
            }

            // 2) SÓLO validar la contraseña CONTRA ESE usuario, NO contra toda la BD
            if (Hash::check($password, $expectedUser->password)) {
                return $expectedUser;
            }

            // 3) Si no coincide, YA NO busca más en otros usuarios.
            //    Si Dac escribe por error la contraseña de Cristian,
            //    la contraseña valdría para Cristian PERO NO es el usuario
            //    del celular 2525 => se rechaza.
            return null;
        }

        // Fallback: sólo cuando NO hay daily_login_phone en sesión
        // (ej: primera vez del día, o LOGIN_PASSWORD_ONLY activo).
        $users = User::all();
        foreach ($users as $user) {
            if (Hash::check($password, $user->password)) {
                return $user;
            }
        }

        return null;
    }

    /**
     * Mostrar la vista de login
     */
    public function showLoginForm(Request $request)
    {
        $needsPhone = $this->needsPhoneValidation($request);
        $returnTo = $request->query('return_to');
        if (!$returnTo) {
            $returnTo = $request->session()->get('return_to');
        }

        return view('auth.calc-login', [
            'needsPhone' => $needsPhone,
            'storedPhone' => $request->session()->get('daily_login_phone'),
            'returnTo' => $returnTo,
        ]);
    }

    /**
     * Inicializa la ruta seleccionada en sesión para el usuario autenticado.
     */
    private function initializeSelectedRouteForUser(Request $request, User $user): void
    {
        // Evitar reusar rutas de sesiones anteriores; establecer según el usuario actual
        $ruta = null;

        if (!empty($user->last_selected_ruta_id)) {
            $ruta = Ruta::where('id_ruta', $user->last_selected_ruta_id)->first();
        }

        if (!$ruta) {
            $ruta = $user->rutas()->where('activa', true)->first();
        }

        if (!$ruta) {
            $ruta = Ruta::where('activa', true)->first();
        }

        $rutaId = $ruta ? (int) $ruta->id_ruta : null;
        $rutaName = $ruta ? ($ruta->nombre_completo ?? $ruta->nombre ?? 'Ruta') : 'Ruta';

        $request->session()->put('selected_ruta_id', $rutaId);
        $request->session()->put('selected_ruta_name', $rutaName);

        // Marcar inicialización para coherencia con EnsureSelectedRoute
        // ¡IMPORTANTE! Debe coincidir EXACTAMENTE con $initializedKey en EnsureSelectedRoute
        $request->session()->put('route_initialized_for_user', $user->id);
    }
}
