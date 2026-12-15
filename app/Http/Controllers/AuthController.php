<?php

namespace App\Http\Controllers;

use App\Mail\Contraseña;
use App\Models\User;
use App\Support\IntranetJwt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(private readonly IntranetJwt $intranetJwt) {}

    public function register(Request $request)
    {
        try {
            $validator = Validator::make(
                $request->all(),
                [
                    'name' => 'nullable|string|max:255',
                    'first_last_name' => 'nullable|string|max:255',
                    'second_last_name' => 'nullable|string|max:255',
                    'email' => 'required|string|email|max:255|unique:users',
                    'password' => 'required|string|min:4',
                    'type_person' => 'required|integer|in:4,5',
                    'phone' => 'required|string|max:20',
                    'collaborator_number' => 'nullable|string|max:20',
                    'birth_date' => 'nullable|date',
                    'curp' => 'nullable|string|max:18|unique:users,curp',
                    'rfc' => 'required|string|max:13|unique:users,rfc',
                    'razon_social' => 'nullable|string|max:255',
                    'representante_legal' => 'nullable|string|max:255',
                    'domicilio_fiscal' => 'nullable|string|max:255',
                ],
                [
                    'name.max' => 'El nombre no puede tener más de 255 caracteres.',
                    'first_last_name.max' => 'El primer apellido no puede tener más de 255 caracteres.',
                    'second_last_name.max' => 'El segundo apellido no puede tener más de 255 caracteres.',
                    'email.required' => 'El correo electrónico es obligatorio.',
                    'email.email' => 'El correo electrónico debe ser una dirección válida.',
                    'email.max' => 'El correo electrónico no puede tener más de 255 caracteres.',
                    'password.required' => 'La contraseña es obligatoria.',
                    'type_person.required' => 'Debes seleccionar un tipo de persona.',
                    'type_person.integer' => 'El tipo de persona debe ser un número.',
                    'type_person.in' => 'El tipo de persona seleccionado no es válido.',
                    'phone.required' => 'El teléfono es obligatorio.',
                    'phone.max' => 'El teléfono no puede tener más de 20 caracteres.',
                    'collaborator_number.string' => 'El número de colaborador debe ser una cadena de texto.',
                    'collaborator_number.max' => 'El número de colaborador no puede tener más de 20 caracteres.',
                    'birth_date.date' => 'La fecha de nacimiento debe ser una fecha válida.',
                    'curp.string' => 'La CURP debe ser una cadena de texto.',
                    'curp.max' => 'La CURP no puede tener más de 18 caracteres.',
                    'rfc.required' => 'El RFC es obligatorio.',
                    'rfc.string' => 'El RFC debe ser una cadena de texto.',
                    'rfc.max' => 'El RFC no puede tener más de 13 caracteres.',
                    'razon_social.max' => 'La razón social no puede tener más de 255 caracteres.',
                    'representante_legal.max' => 'El representante legal no puede tener más de 255 caracteres.',
                    'domicilio_fiscal.max' => 'El domicilio fiscal no puede tener más de 255 caracteres.',
                ]
            );

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $data = $request->all();
            $data['password'] = Hash::make($request->password);
            $data['type_user'] = User::Student;

            $user = User::create($data);

            $token = $user->createToken('auth_token', ['auth:credentials'])->plainTextToken;

            return response()->json([
                'message' => 'Usuario registrado exitosamente',
                'user' => $user,
                'token' => $token,
                'auth_source' => 'credentials',
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Registro fallido',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function login(Request $request)
    {
        // Si no se envían credenciales por formulario y viene petición sin email/password,
        // delegar a autenticación por cookie JWT de la intranet.
        if (! $request->has('email') && ! $request->has('password')) {
            return $this->loginIntranet($request);
        }

        try {
            $validator = Validator::make($request->all(), [
                'email' => 'required|string|email',
                'password' => 'required|string',
            ], [
                'email.required' => 'El correo electrónico es obligatorio.',
                'email.email' => 'El correo electrónico debe ser una dirección válida.',
                'password.required' => 'La contraseña es obligatoria.',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $user = User::where('email', $request->email)->first();

            if (! $user) {
                return response()->json(['error' => 'El usuario no existe.'], 404);
            }

            if (! Hash::check($request->password, $user->password)) {
                return response()->json(['error' => 'Contraseña incorrecta.'], 401);
            }

            $token = $user->createToken('auth_token', ['auth:credentials'])->plainTextToken;

            return response()->json([
                'message' => 'Inicio de sesión exitoso',
                'user' => $user,
                'token' => $token,
                'auth_source' => 'credentials',
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Error de inicio de sesión',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function loginIntranet(Request $request)
    {
        $validation = $this->intranetJwt->validateRequest($request);

        if (! $validation['valid']) {
            return response()->json([
                'code' => $validation['code'],
                'message' => $validation['message'],
            ], 401);
        }

        $decoded = $validation['payload'];

        $rhId = $decoded->id_colaborador ?? null;
        $collaboratorNumber = isset($decoded->numero_colaborador) && trim((string) $decoded->numero_colaborador) !== ''
            ? trim((string) $decoded->numero_colaborador)
            : null;
        $email = isset($decoded->correo) && is_string($decoded->correo) && trim($decoded->correo) !== '' && strtoupper(trim($decoded->correo)) !== 'SIN ASIGNAR'
            ? strtolower(trim($decoded->correo))
            : null;
        $name = isset($decoded->nombre) && trim((string) $decoded->nombre) !== ''
            ? trim((string) $decoded->nombre)
            : null;
        $position = isset($decoded->puesto) && trim((string) $decoded->puesto) !== ''
            ? trim((string) $decoded->puesto)
            : null;

        $hasExternalRhColumn = Schema::hasColumn('users', 'external_rh_id');

        $user = null;

        if ($hasExternalRhColumn && $rhId !== null && $rhId !== '') {
            $user = User::where('external_rh_id', $rhId)->first();
        }

        if (! $user && $collaboratorNumber !== null) {
            $user = User::where('collaborator_number', $collaboratorNumber)->first();
        }

        if (! $user && $email !== null) {
            $user = User::where('email', $email)->first();
        }

        if ($user) {
            $updates = [];

            if ($hasExternalRhColumn && $rhId !== null && $rhId !== '') {
                $updates['external_rh_id'] = $rhId;
            }

            if ($collaboratorNumber !== null) {
                $updates['collaborator_number'] = $collaboratorNumber;
            }

            if ($email !== null && empty($user->email)) {
                $updates['email'] = $email;
            }

            if ($position !== null) {
                $updates['position'] = $position;
            }

            if ($name !== null && empty($user->name)) {
                $updates['name'] = $name;
            }

            if (! empty($updates)) {
                $user->update($updates);
            }
        } else {
            $createData = [
                'name' => $name ?? 'Colaborador',
                'email' => $email,
                'collaborator_number' => $collaboratorNumber,
                'position' => $position,
                'type_user' => User::Corporativo,
                'type_person' => User::Fisica,
                'url' => $collaboratorNumber ? ($collaboratorNumber.'_f') : null,
                'estado' => 2,
                'password' => Hash::make(Str::random(40)),
            ];

            if ($hasExternalRhColumn && $rhId !== null && $rhId !== '') {
                $createData['external_rh_id'] = $rhId;
            }

            $user = User::create($createData);
        }

        $token = $user->createToken(
            IntranetJwt::TOKEN_NAME_INTRANET,
            [IntranetJwt::TOKEN_ABILITY_INTRANET]
        )->plainTextToken;

        return response()->json([
            'message' => 'Autenticación exitosa',
            'token' => $token,
            'user' => $user,
            'auth_source' => 'intranet',
        ], 200);
    }

    public function loginByNumber($collaborator_number)
    {
        try {
            $user = User::where('collaborator_number', $collaborator_number)->first();

            if (! $user) {
                return response()->json([
                    'error' => 'Empleado no encontrado.',
                ], 404);
            }

            $token = $user->createToken('collaborator_auth_token', ['auth:collaborator'])->plainTextToken;

            return response()->json([
                'message' => 'Autenticación exitosa',
                'user' => $user,
                'token' => $token,
                'auth_source' => 'collaborator',
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Error al autenticar empleado',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function user(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'first_last_name' => $user->first_last_name,
            'second_last_name' => $user->second_last_name,
            'email' => $user->email,
            'type_user' => $user->type_user,
            'phone' => $user->phone ?? $user->phone_number,
            'type_person' => $user->type_person,
            'collaborator_number' => $user->collaborator_number,
            'auth_source' => $this->intranetJwt->isIntranetSession($user) ? 'intranet' : 'credentials',
        ], 200);
    }

    public function checkSession(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'authenticated' => true,
            'auth_source' => $this->intranetJwt->isIntranetSession($user) ? 'intranet' : 'credentials',
        ], 200);
    }

    public function me(Request $request)
    {
        try {
            $user = $request->user()->load('imageProfile');

            if (! $user->imageProfile) {
                $user->imageProfile = (object) [
                    'url' => asset('images/default.png'),
                ];
            }

            return response()->json([
                'message' => 'Usuario autenticado',
                'user' => $user,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Error al obtener el usuario',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function resetPassword(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'current_password' => 'required|string',
                'password' => 'required|string|min:4|confirmed',
            ], [
                'current_password.required' => 'La contraseña actual es obligatoria.',
                'password.required' => 'La nueva contraseña es obligatoria.',
                'password.min' => 'La nueva contraseña debe tener al menos 4 caracteres.',
                'password.confirmed' => 'La confirmación de la contraseña no coincide.',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $user = $request->user();

            if (! Hash::check($request->current_password, $user->password)) {
                return response()->json([
                    'error' => 'La contraseña actual es incorrecta.',
                ], 401);
            }

            $user->password = Hash::make($request->password);
            $user->save();

            return response()->json([
                'message' => 'Contraseña actualizada exitosamente',
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Error al actualizar la contraseña',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function updateProfile(Request $request)
    {
        try {
            $user = $request->user();

            $validator = Validator::make($request->all(), [
                'name' => 'nullable|string|max:255',
                'first_last_name' => 'nullable|string|max:255',
                'second_last_name' => 'nullable|string|max:255',
                'email' => 'required|string|email|max:255|unique:users,email,'.$user->id,
                'phone' => 'required|string|max:20',
                'type_person' => 'required|integer|in:4,5',
                'birth_date' => 'nullable|date',
                'curp' => 'nullable|string|max:18|unique:users,curp,'.$user->id,
                'rfc' => 'required|string|max:13|unique:users,rfc,'.$user->id,
                'razon_social' => 'nullable|string|max:255',
                'representante_legal' => 'nullable|string|max:255',
                'domicilio_fiscal' => 'nullable|string|max:255',
                'collaborator_number' => 'nullable|string|max:10',
            ], [
                'email.required' => 'El correo electrónico es obligatorio.',
                'email.email' => 'El correo electrónico debe ser una dirección válida.',
                'email.unique' => 'Este correo electrónico ya está registrado.',
                'phone.required' => 'El teléfono es obligatorio.',
                'phone.max' => 'El teléfono no puede tener más de 20 caracteres.',
                'type_person.required' => 'Debes seleccionar un tipo de persona.',
                'type_person.in' => 'El tipo de persona seleccionado no es válido.',
                'curp.unique' => 'La CURP ya está registrada.',
                'rfc.required' => 'El RFC es obligatorio.',
                'rfc.unique' => 'El RFC ya está registrado.',
                'collaborator_number.max' => 'El número de colaborador no puede superar los 10 caracteres.',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $user->update($request->only([
                'name',
                'first_last_name',
                'second_last_name',
                'email',
                'phone',
                'type_person',
                'birth_date',
                'curp',
                'rfc',
                'razon_social',
                'representante_legal',
                'domicilio_fiscal',
                'collaborator_number',
            ]));

            return response()->json([
                'message' => 'Perfil actualizado correctamente',
                'user' => $user,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Error al actualizar el perfil',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function profileImageUpdate(Request $request)
    {
        try {
            $user = $request->user();

            $validator = Validator::make($request->all(), [
                'image' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
            ], [
                'image.required' => 'La imagen es obligatoria.',
                'image.image' => 'El archivo debe ser una imagen.',
                'image.mimes' => 'La imagen debe ser jpeg, png, jpg o gif.',
                'image.max' => 'La imagen no debe pesar más de 2MB.',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $file = $request->file('image');
            $filename = time().'_'.$file->getClientOriginalName();
            $path = $file->storeAs('profile', $filename, 'public');

            $url = asset('storage/'.$path);

            if ($user->imageProfile) {
                $oldPath = str_replace(asset('storage').'/', '', $user->imageProfile->url);
                if (Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }

                $user->imageProfile->update(['url' => $url]);
            } else {
                $user->imageProfile()->create(['url' => $url]);
            }

            return response()->json([
                'message' => 'Imagen de perfil actualizada correctamente',
                'image' => ['url' => $url],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Error al actualizar la imagen de perfil',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function forgotPassword(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'email' => 'required|string|email',
            ], [
                'email.required' => 'El correo electrónico es obligatorio.',
                'email.email' => 'El correo electrónico debe ser una dirección válida.',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $user = User::where('email', $request->email)->first();

            if (! $user) {
                return response()->json([
                    'error' => 'El correo electrónico no está registrado en el sistema.',
                ], 404);
            }

            $randomPassword = Str::random(8);
            $user->password = Hash::make($randomPassword);
            $user->save();

            $url = getBaseUrl();

            if ($request->has('preview') && $request->preview == true) {
                return view('mail.contraseña', compact('randomPassword', 'user', 'url'));
            }

            try {
                Mail::to($user->email)->send(new Contraseña($randomPassword, $user, $url));
            } catch (\Exception $e) {
                return response()->json([
                    'error' => 'No se pudo enviar el correo',
                    'message' => $e->getMessage(),
                ], 500);
            }

            return response()->json([
                'message' => 'Se ha enviado un correo electrónico con la nueva contraseña.',
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Error en el proceso de recuperación de contraseña',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function registerColaborator(Request $request)
    {
        try {
            $validator = Validator::make(
                $request->all(),
                [
                    'name' => 'required|string|max:255',
                    'first_last_name' => 'required|string|max:255',
                    'second_last_name' => 'required|string|max:255',
                    'email' => 'required|string|email|max:255|unique:users',
                    'phone' => 'nullable|string|max:20',
                    'collaborator_number' => 'required|string|max:20',
                    'birth_date' => 'required|date',
                    'curp' => 'required|string|max:18|unique:users,curp',
                    'rfc' => 'required|string|max:13|unique:users,rfc',
                    'position' => 'required|string|max:255',
                ],
                [
                    'name.required' => 'El nombre es obligatorio.',
                    'first_last_name.required' => 'El primer apellido es obligatorio.',
                    'second_last_name.required' => 'El segundo apellido es obligatorio.',
                    'email.required' => 'El correo electrónico es obligatorio.',
                    'email.email' => 'El correo electrónico debe ser una dirección válida.',
                    'email.max' => 'El correo electrónico no puede tener más de 255 caracteres.',
                    'phone.max' => 'El teléfono no puede tener más de 20 caracteres.',
                    'collaborator_number.required' => 'El número de colaborador es obligatorio.',
                    'collaborator_number.max' => 'El número de colaborador no puede tener más de 20 caracteres.',
                    'birth_date.required' => 'La fecha de nacimiento es obligatoria.',
                    'curp.required' => 'La CURP es obligatoria.',
                    'curp.max' => 'La CURP no puede tener más de 18 caracteres.',
                    'rfc.required' => 'El RFC es obligatorio.',
                    'rfc.max' => 'El RFC no puede tener más de 13 caracteres.',
                    'position.required' => 'El puesto es obligatorio.',
                ]
            );

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $data = $request->all();
            $data['password'] = Hash::make('password');
            $data['type_user'] = User::Corporativo;
            $data['type_person'] = User::Fisica;
            $data['url'] = $request->collaborator_number.'_f';

            $user = User::create($data);

            $token = $user->createToken('collaborator_auth_token', ['auth:collaborator'])->plainTextToken;

            return response()->json([
                'message' => 'Usuario registrado exitosamente',
                'user' => $user,
                'token' => $token,
                'auth_source' => 'collaborator',
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Registro fallido',
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
