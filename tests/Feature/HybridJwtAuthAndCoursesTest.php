<?php

namespace Tests\Feature;

use App\Models\categories;
use App\Models\Course;
use App\Models\Segment;
use App\Models\User;
use App\Support\IntranetJwt;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HybridJwtAuthAndCoursesTest extends TestCase
{
    use RefreshDatabase;

    private string $jwtSecret = 'test_intranet_jwt_secret_key_1234567890';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'jwt.secret_rh' => $this->jwtSecret,
            'jwt.cookie_name' => 'token',
            'jwt.require_intranet_cookie' => true,
        ]);
    }

    private function makeIntranetJwt(array $overrides = []): string
    {
        $payload = array_merge([
            'id_colaborador' => 520,
            'numero_colaborador' => 'EMP520',
            'nombre' => 'Abraham Hernández',
            'correo' => 'abraham@ldrsolutions.com.mx',
            'marca' => 'FOTON',
            'puesto' => 'Administrador Capacitación',
            'area' => 'Capacitación',
            'nombre_sede' => 'Corporativo',
            'iat' => time() - 60,
            'exp' => time() + 3600,
        ], $overrides);

        return JWT::encode($payload, $this->jwtSecret, 'HS256');
    }

    public function test_intranet_cookie_login_creates_corporativo_user_and_preserves_existing_role(): void
    {
        $jwt = $this->makeIntranetJwt([
            'id_colaborador' => 901,
            'numero_colaborador' => 'COL901',
            'nombre' => 'Colaborador Nuevo',
            'correo' => 'nuevo@ldrsolutions.com.mx',
        ]);

        $response = $this->withCredentials()
            ->withUnencryptedCookie('token', $jwt)
            ->postJson('/api/login/intranet');

        $response->assertOk()
            ->assertJsonPath('auth_source', 'intranet')
            ->assertJsonPath('user.type_user', User::Corporativo)
            ->assertJsonPath('user.collaborator_number', 'COL901');

        // Si ya existe como Admin (type_user = 1), debe conservar su rol Admin
        $admin = User::create([
            'name' => 'Admin Existente',
            'email' => 'abraham@ldrsolutions.com.mx',
            'collaborator_number' => 'EMP520',
            'type_user' => User::Admin,
            'type_person' => User::Fisica,
            'password' => Hash::make('secret123'),
        ]);

        $adminJwt = $this->makeIntranetJwt();

        $adminLogin = $this->withCredentials()
            ->withUnencryptedCookie('token', $adminJwt)
            ->postJson('/api/login');

        $adminLogin->assertOk()
            ->assertJsonPath('auth_source', 'intranet')
            ->assertJsonPath('user.id', $admin->id)
            ->assertJsonPath('user.type_user', User::Admin);
    }

    public function test_expired_intranet_cookie_returns_401_session_expired_code(): void
    {
        // Sin cookie en login inicial devuelve INTRANET_COOKIE_MISSING (permite login normal a clientes externos)
        $this->withCredentials()
            ->postJson('/api/login/intranet')
            ->assertStatus(401)
            ->assertJsonPath('code', IntranetJwt::CODE_COOKIE_MISSING);

        // Con cookie expirada en login inicial devuelve INTRANET_SESSION_EXPIRED (dispara alerta y redirige a intranet)
        $initialExpiredJwt = $this->makeIntranetJwt([
            'iat' => time() - 7200,
            'exp' => time() - 10,
        ]);

        $this->withCredentials()
            ->withUnencryptedCookie('token', $initialExpiredJwt)
            ->postJson('/api/login/intranet')
            ->assertStatus(401)
            ->assertJsonPath('code', IntranetJwt::CODE_SESSION_EXPIRED);

        $validJwt = $this->makeIntranetJwt();

        $loginResponse = $this->withCredentials()
            ->withUnencryptedCookie('token', $validJwt)
            ->postJson('/api/login/intranet');

        $loginResponse->assertOk();
        $sanctumToken = $loginResponse->json('token');

        // Con cookie válida pasa /api/session/check y /api/user
        $this->withCredentials()
            ->withHeader('Authorization', 'Bearer '.$sanctumToken)
            ->withUnencryptedCookie('token', $validJwt)
            ->getJson('/api/session/check')
            ->assertOk()
            ->assertJsonPath('authenticated', true)
            ->assertJsonPath('auth_source', 'intranet');

        // Con cookie expirada devuelve 401 + INTRANET_SESSION_EXPIRED para disparar alerta en frontend
        $expiredJwt = $this->makeIntranetJwt([
            'iat' => time() - 7200,
            'exp' => time() - 10,
        ]);

        $this->withCredentials()
            ->withHeader('Authorization', 'Bearer '.$sanctumToken)
            ->withUnencryptedCookie('token', $expiredJwt)
            ->getJson('/api/session/check')
            ->assertStatus(401)
            ->assertJsonPath('code', IntranetJwt::CODE_SESSION_EXPIRED);

        // Si el navegador eliminó la cookie durante una sesión de intranet activa, también devuelve INTRANET_SESSION_EXPIRED
        $this->withCredentials()
            ->withHeader('Authorization', 'Bearer '.$sanctumToken)
            ->getJson('/api/session/check')
            ->assertStatus(401)
            ->assertJsonPath('code', IntranetJwt::CODE_SESSION_EXPIRED);

        // Si cambia a otro colaborador en la intranet devuelve 401 + INTRANET_USER_MISMATCH
        $otherUserJwt = $this->makeIntranetJwt([
            'id_colaborador' => 999,
            'numero_colaborador' => 'OTRO999',
            'correo' => 'otro@ldrsolutions.com.mx',
        ]);

        $this->withCredentials()
            ->withHeader('Authorization', 'Bearer '.$sanctumToken)
            ->withUnencryptedCookie('token', $otherUserJwt)
            ->getJson('/api/user')
            ->assertStatus(401)
            ->assertJsonPath('code', IntranetJwt::CODE_USER_MISMATCH);
    }

    public function test_external_customer_login_works_without_intranet_cookie_even_when_cookie_required(): void
    {
        $register = $this->postJson('/api/register', [
            'name' => 'Cliente Externo',
            'first_last_name' => 'Pérez',
            'second_last_name' => 'López',
            'email' => 'cliente@empresa.com',
            'password' => '123456',
            'type_person' => User::Fisica,
            'phone' => '5512345678',
            'rfc' => 'PELC900101ABC',
        ]);

        $register->assertStatus(201)
            ->assertJsonPath('auth_source', 'credentials');

        $login = $this->postJson('/api/login', [
            'email' => 'cliente@empresa.com',
            'password' => '123456',
        ]);

        $login->assertOk()
            ->assertJsonPath('auth_source', 'credentials');

        $customerToken = $login->json('token');

        // Sin cookie de intranet y con AUTH_REQUIRE_INTRANET_COOKIE=true, el cliente externo puede operar normalmente
        $this->withHeader('Authorization', 'Bearer '.$customerToken)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', 'cliente@empresa.com')
            ->assertJsonPath('type_user', User::Student)
            ->assertJsonPath('auth_source', 'credentials');

        $this->withHeader('Authorization', 'Bearer '.$customerToken)
            ->getJson('/api/favorites')
            ->assertOk();
    }

    public function test_migrated_catalog_and_courses_endpoints_work_in_laravel_13(): void
    {
        $admin = User::create([
            'name' => 'Admin Cursos',
            'email' => 'admin.cursos@ldrsolutions.com.mx',
            'type_user' => User::Admin,
            'type_person' => User::Fisica,
            'password' => Hash::make('admin123'),
        ]);

        $token = $admin->createToken('auth_token', ['auth:credentials'])->plainTextToken;

        $categoryRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/categories', [
                'name' => 'Tractocamiones',
                'description' => 'Capacitación técnica',
                'estado' => 2,
            ]);
        $categoryRes->assertStatus(201);
        $categoryId = categories::first()->id;

        $segmentRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/segments', [
                'name' => 'Pesados',
                'description' => 'Unidades pesadas',
                'estado' => 2,
            ]);
        $segmentRes->assertStatus(201);
        $segmentId = Segment::first()->id;

        $courseRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/course', [
                'category_id' => $categoryId,
                'segment_id' => $segmentId,
                'title' => 'Curso Motor ISG',
                'description' => 'Diagnóstico electrónico',
                'modality' => 'presencial',
                'duration' => '8 horas',
            ]);
        $courseRes->assertStatus(201);

        $this->getJson('/api/coursePublic')
            ->assertOk()
            ->assertJsonCount(1);

        $this->assertEquals(1, Course::count());
    }
}
