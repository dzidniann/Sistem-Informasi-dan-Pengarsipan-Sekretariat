<?php

namespace Tests\Feature;

use App\Models\{Arsip, Bidang, Consultation, ConsultationMessage, KategoriArsip, LegalCategory, LegalDocument, Role, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StaffPortalAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('protected');
    }

    public function test_staff_can_read_peer_archives_and_upload_to_their_own_bidang(): void
    {
        /** @var User $staff */
        $staff = User::factory()->createOne();
        $staff->bidang->update(['akses_semua_bidang' => true]);
        $staff = $staff->fresh();
        $peer = User::factory()->createOne(['bidang_id' => $staff->bidang_id]);
        $category = KategoriArsip::create(['nama' => 'Privat', 'bidang_id' => $staff->bidang_id]);
        $archive = Arsip::create([
            'judul_file' => 'Arsip lama', 'tanggal' => today(), 'file_path' => 'arsip/old.pdf',
            'kategori_id' => $category->id, 'bidang_id' => $staff->bidang_id, 'uploaded_by' => $peer->id,
        ]);
        Storage::disk('protected')->put($archive->file_path, '%PDF-1.4 private');
        $this->actingAs($staff);
        $this->get(route('arsip.index'))->assertOk()->assertSee('Arsip lama')->assertSee('Privat')->assertDontSee('Arsip Sekretariat');
        $this->get(route('arsip.show', $archive))->assertOk()->assertSee('Arsip lama');
        $this->post(route('arsip.store'), [
            'judul_file' => 'Baru', 'tanggal' => today()->toDateString(), 'kategori_id' => $category->id,
            'file' => UploadedFile::fake()->createWithContent('new.pdf', '%PDF-1.4 file'),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $uploaded = Arsip::where('judul_file', 'Baru')->sole();
        $this->assertEquals($staff->id, $uploaded->uploaded_by);
        $this->assertEquals($staff->bidang_id, $uploaded->bidang_id);
        Storage::disk('protected')->assertExists($uploaded->file_path);
        $this->get(route('log-aktivitas.index'))->assertForbidden();
        $this->get(route('dashboard.rekap-bulanan'))->assertForbidden();
        $this->get(route('dashboard.staf'))->assertRedirect(route('employee.consultations.index'));
        $this->assertDatabaseCount('arsips', 2);
        $this->assertFalse($staff->bisaAksesSemuaBidang());
        $this->get('/storage/'.$archive->file_path)->assertOk();
        $this->actingAs($peer)->get(route('uploads.show', ['path' => $uploaded->file_path, 'download' => 1]))
            ->assertOk()->assertDownload(basename($uploaded->file_path));
    }

    public function test_staff_upload_form_stays_visible_and_enables_saving_when_a_category_is_added(): void
    {
        $staff = User::factory()->createOne();
        $this->actingAs($staff)->get(route('arsip.index'))
            ->assertOk()->assertSee('Hubungi admin')
            ->assertSeeInOrder(['Kategori *', 'Judul File *', 'Tanggal *', 'Berkas *', 'Simpan'])
            ->assertSee('<button type="submit" class="button button-primary" disabled', false);

        KategoriArsip::create(['nama' => 'Surat internal', 'bidang_id' => $staff->bidang_id]);
        $this->get(route('arsip.index'))->assertOk()->assertSee('Surat internal')
            ->assertDontSee('Hubungi admin')->assertSee('Simpan')
            ->assertDontSee('<button type="submit" class="button button-primary" disabled', false);
    }

    public function test_staff_can_consult_and_read_published_library_documents_with_restricted_navigation(): void
    {
        /** @var User $staff */
        $staff = User::factory()->createOne();
        /** @var User $other */
        $other = User::factory()->createOne();
        $this->actingAs($staff)->post(route('employee.consultations.store'), [
            'title' => 'Pertanyaan staf', 'description' => 'Mohon konsultasi hukum',
        ])->assertSessionHasNoErrors()->assertRedirect(route('employee.consultations.index'));
        $consultation = Consultation::sole();
        $this->get(route('employee.consultations.index'))->assertOk()
            ->assertSee('Pertanyaan staf')->assertDontSee('Upload Berkas')->assertSee('Arsip Bidang')->assertDontSee('Log Aktivitas');
        $this->get(route('employee.consultations.create'))->assertOk();
        $this->get(route('employee.consultations.show', $consultation))->assertOk();
        $this->actingAs($other)->get(route('employee.consultations.show', $consultation))->assertForbidden();
        /** @var User $legal */
        $legal = User::factory()->createOne(['role_id' => Role::firstOrCreate(['nama' => 'legal-admin'])->id]);
        $category = LegalCategory::create(['name' => 'Peraturan']);
        $document = LegalDocument::create([
            'name' => 'Bacaan pegawai', 'category_id' => $category->id, 'file_path' => 'legal/published.pdf',
            'created_by' => $legal->id, 'status' => 'ACTIVE', 'is_published' => true, 'expiry_date' => today()->addYear(),
        ]);
        Storage::disk('protected')->put($document->file_path, '%PDF-1.4 published');
        $this->actingAs($staff)->get(route('library.index'))->assertOk()->assertSee('Bacaan pegawai');
        $this->get(route('library.show', $document))->assertOk();
        $this->get('/storage/'.$document->file_path)->assertOk();
        $document->update(['is_published' => false]);
        $this->get('/storage/'.$document->file_path)->assertNotFound();
    }

    public function test_employee_migration_preserves_accounts_and_consultation_ownership_and_can_be_retried(): void
    {
        $legacyRole = Role::create(['nama' => 'employee']);
        /** @var User $old */
        $old = User::factory()->createOne(['role_id' => $legacyRole->id, 'is_active' => false]);
        $password = $old->password;
        $consultation = Consultation::create(['user_id' => $old->id, 'title' => 'Riwayat lama', 'description' => 'Tetap disimpan']);
        $message = ConsultationMessage::create(['consultation_id' => $consultation->id, 'user_id' => $old->id, 'message' => 'Pesan lama']);
        $migration = require database_path('migrations/2026_11_25_100000_merge_employee_into_staff_role.php');
        $migration->up();
        $migration->up();
        $moved = $old->fresh();
        $this->assertSame('staf-bidang', $moved->role->nama);
        $this->assertSame($old->bidang_id, $moved->bidang_id);
        $this->assertSame($password, $moved->password);
        $this->assertFalse((bool) $moved->is_active);
        $this->assertSame($old->id, $consultation->fresh()->user_id);
        $this->assertSame($old->id, $message->fresh()->user_id);
        $this->assertDatabaseMissing('roles', ['nama' => 'employee']);
        $this->assertSame(1, Role::where('nama', 'staf-bidang')->count());
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->seed(\Database\Seeders\LegalSeeder::class);
        $this->assertDatabaseMissing('roles', ['nama' => 'employee']);
    }

    public function test_retired_employee_role_is_hidden_and_rejected_by_admin_user_creation(): void
    {
        $legacyRole = Role::create(['nama' => 'employee']);
        /** @var User $admin */
        $admin = User::factory()->createOne(['role_id' => Role::firstOrCreate(['nama' => 'super-admin'])->id]);
        $this->actingAs($admin)->get(route('pengguna.index'))->assertOk()
            ->assertViewHas('roles', fn ($roles) => ! $roles->contains('id', $legacyRole->id));
        $this->get(route('role.index'))->assertOk()
            ->assertViewHas('roles', fn ($roles) => ! $roles->contains('id', $legacyRole->id));
        $this->postJson(route('pengguna.store'), [
            'name' => 'Akun baru', 'email' => 'new@example.test', 'password' => 'password123',
            'role_id' => $legacyRole->id, 'bidang_id' => $admin->bidang_id,
        ])->assertUnprocessable()->assertJsonValidationErrors('role_id');
        $this->postJson(route('pengguna.store'), [
            'name' => 'Staf baru', 'email' => 'staff@example.test', 'password' => 'password123',
            'role_id' => Role::where('nama', 'staf-bidang')->value('id'), 'bidang_id' => $admin->bidang_id,
        ])->assertRedirect();
        $created = User::where('email', 'staff@example.test')->firstOrFail();
        $this->assertSame('staf-bidang', $created->role->nama);
        $this->putJson(route('pengguna.update', $created), [
            'name' => $created->name, 'email' => $created->email,
            'role_id' => $legacyRole->id, 'bidang_id' => $admin->bidang_id,
        ])->assertUnprocessable()->assertJsonValidationErrors('role_id');
    }

    public function test_employee_waiting_for_migration_already_has_the_same_portal_restrictions(): void
    {
        /** @var User $old */
        $old = User::factory()->createOne(['role_id' => Role::create(['nama' => 'employee'])->id]);
        $this->actingAs($old)->get(route('arsip.index'))->assertForbidden();
        $this->get(route('log-aktivitas.index'))->assertForbidden();
        $this->get(route('employee.consultations.index'))->assertOk();
        $this->get(route('library.index'))->assertOk();
    }
}
