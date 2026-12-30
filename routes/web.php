<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/
use App\Http\Controllers\LoginController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\PerguruantinggiController;
use App\Http\Controllers\MahasiswaController;
use App\Http\Controllers\LogkehadiranController;
use App\Http\Controllers\KategoriKegiatanController;
use App\Http\Controllers\CapaianKegiatanController;
use App\Http\Controllers\LapcapaiankegiatanController;
use App\Http\Controllers\PenguranganSampahDashboardController;
use App\Http\Controllers\CapaianProgramExportController;
use App\Http\Controllers\LogExportController;
use App\Http\Controllers\LogharianExportController;
use App\Http\Controllers\RekapsampahController;
use App\Http\Controllers\NilaifreeformController;

use App\Http\Controllers\LogkegiatanController;
use App\Http\Controllers\PendataanPemilahanSampahController;
use App\Http\Controllers\AdmlogkegiatanController;
use App\Http\Controllers\AdmlogkehadiranController;
use App\Http\Controllers\AdmlogbulananController;
use App\Http\Controllers\AdmmentoringController;

use App\Http\Controllers\DplController;
use App\Http\Controllers\DpllaporanController;
use App\Http\Controllers\DplmentoringController;
use App\Http\Controllers\DplkonversinilaiController;
use App\Http\Controllers\DplfreeformController;

use App\Http\Controllers\KecamatanController;
use App\Http\Controllers\PanduanController;
use App\Http\Controllers\FaqController;
use App\Http\Controllers\PanduanPublikController;
use App\Http\Controllers\PelaksanaanKknController;
use App\Http\Controllers\RencanaKerjaController;
use App\Http\Controllers\RealisasiKerjaController;
use App\Http\Controllers\DokumenKerjaPublikController;
use App\Http\Controllers\EvaluasiKegiatanPublikController;
use App\Http\Controllers\DesaController;
use App\Http\Controllers\PjdesaController;
use App\Http\Controllers\DesaprofileController;
use App\Http\Controllers\PicdlhController;
use App\Http\Controllers\LokasiprogramController;

use App\Http\Controllers\LogbulananController;
use App\Http\Controllers\MhsprofileController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PtpesertaController;
use App\Http\Controllers\AdmlaporandplController;

use App\Http\Controllers\AdmlogharianController;
use App\Http\Controllers\TugasakhirController;
use App\Http\Controllers\LaptugasakhirController;
use App\Http\Controllers\DpllaptugasakhirController;
use App\Http\Controllers\AdmstructureformController;
use App\Http\Controllers\AdmfreeformController;
use App\Http\Controllers\AdmevaluasikegiatanController;
use App\Http\Controllers\PtevaluasikegiatanController;
use App\Http\Controllers\PtmahasiswaController;
use App\Http\Controllers\PtdplController;
use App\Http\Controllers\PttugasakhirController;
use App\Http\Controllers\PtpjdesaController;
use App\Http\Controllers\PicpjController;

use App\Http\Controllers\SaranController;
use App\Http\Controllers\CapaianKpiController;

Route::get('/', [LoginController::class, 'landing'])->middleware('throttle:peta')->name('landing');

// Redirect 301 URL lama (sebelum rename) ke URL baru; sub-path & query string ikut
foreach ([
    'kpi' => 'kategori-kegiatan',
    'kpicapaian' => 'capaiankegiatan',
    'lapcapaiankpi' => 'lapcapaiankegiatan',
    'dashboardkpi' => 'dashboard-pengurangan-sampah',
] as $old => $new) {
    Route::get($old.'/{path?}', function (Request $request, ?string $path = null) use ($new) {
        // Tolak CR/LF/NUL & segmen '..' (termasuk hasil decode ganda)
        if ($path !== null && preg_match('#[\r\n\0]|(^|/)\.\.(/|$)#', $path.'/'.rawurldecode($path))) {
            abort(404);
        }

        return redirect()->to(
            $new.($path !== null ? '/'.$path : '').($request->getQueryString() ? '?'.$request->getQueryString() : ''),
            301
        );
    })->where('path', '.*');
}

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'index'])->name('login');
    Route::put('login', [LoginController::class, 'proseslogin'])->middleware('throttle:30,1');
    Route::get('login/token', [LoginController::class, 'token'])->middleware('throttle:30,1')->name('login.token');
});

// Data publik landing: terbuka untuk tamu & user login
Route::get('login/laporan', [LoginController::class, 'laporan'])->middleware('throttle:30,1')->name('login.laporan');
Route::get('login/data-sampah', [RekapsampahController::class, 'publik'])->middleware('throttle:30,1')->name('login.data-sampah');
Route::get('login/capaian-kpi', [CapaianKpiController::class, 'publik'])->middleware('throttle:30,1')->name('login.capaian-kpi');
Route::get('login/capaian-kpi/detail', [CapaianKpiController::class, 'detailPublik'])->middleware('throttle:peta')->name('login.capaian-kpi.detail');
Route::get('login/peta', [LoginController::class, 'peta'])->middleware('throttle:peta')->name('login.peta');
Route::get('login/peta/filter', [LoginController::class, 'petaFilter'])->middleware('throttle:peta')->name('login.peta.filter');
// Generate xlsx lebih berat: throttle lebih ketat
Route::get('login/laporan/export', [CapaianProgramExportController::class, 'publik'])->middleware('throttle:10,1')->name('login.laporan.export');
Route::get('login/data-peserta/export', [LoginController::class, 'dataPesertaExport'])->middleware('throttle:10,1')->name('login.data-peserta.export');

Route::get('login/peserta', [LoginController::class, 'peserta'])->middleware('throttle:peta')->name('login.peserta');
Route::get('login/status-list', [LoginController::class, 'statusList'])->middleware('throttle:status-list')->name('login.status-list');
// Rencana & Realisasi Kerja PT (tabel Perguruan Tinggi Peserta)
Route::get('login/dokumen-kerja', [DokumenKerjaPublikController::class, 'index'])->middleware('throttle:peta')->name('login.dokumen-kerja');
Route::get('login/dokumen-kerja/{jenis}/{id}', [DokumenKerjaPublikController::class, 'file'])
    ->whereIn('jenis', array_keys(DokumenKerjaPublikController::MODELS))
    ->whereUuid('id')
    ->middleware('throttle:public-download')
    ->name('login.dokumen-kerja.file');
// Evaluasi Kegiatan PT (tabel Perguruan Tinggi Peserta)
Route::get('login/evaluasi-kegiatan', [EvaluasiKegiatanPublikController::class, 'index'])->middleware('throttle:peta')->name('login.evaluasi-kegiatan');

Route::middleware('auth')->group(function () {
    Route::get('home', [HomeController::class, 'index'])->name('home');
    Route::get('home/{lokasi}', [HomeController::class, 'index'])->name('home.lokasi')->middleware('user.guard');
    Route::get('setting', [SettingController::class, 'index']);
    Route::put('setting/update', [SettingController::class, 'update'])->middleware('throttle:sensitive');

    Route::get('profile', [ProfileController::class, 'index']);
    Route::get('profile/data', [ProfileController::class, 'data']);
    Route::get('profile/getPoto', [ProfileController::class, 'getPoto'])->name('profile.getPoto');
    Route::get('profile/uploadpoto', [ProfileController::class, 'uploadpoto'])->name('profile.uploadpoto');
    Route::put('profile/prosesuploadpoto', [ProfileController::class, 'prosesuploadpoto'])->middleware('throttle:sensitive');
    Route::put('profile/update', [ProfileController::class, 'update']);

    Route::get('mhsprofile', [MhsprofileController::class, 'index'])->name('mhsprofile');
    Route::get('mhsprofile/data', [MhsprofileController::class, 'data']);
    Route::get('mhsprofile/getPoto', [MhsprofileController::class, 'getPoto'])->name('mhsprofile.getPoto');
    Route::get('mhsprofile/uploadpoto', [MhsprofileController::class, 'uploadpoto'])->name('mhsprofile.uploadpoto');
    Route::put('mhsprofile/prosesuploadpoto', [MhsprofileController::class, 'prosesuploadpoto'])->middleware('throttle:sensitive');
    Route::put('mhsprofile/update', [MhsprofileController::class, 'update']);
    Route::get('mhsprofile/formlokasi', [MhsprofileController::class, 'formlokasi']);
    Route::put('mhsprofile/setlokasi', [MhsprofileController::class, 'setlokasi']);

    Route::post('logout', [LoginController::class, 'logout'])->name('logout');
});
Route::put('saran/insert', [SaranController::class, 'insert'])->middleware('throttle:public-form');

// Panduan aktif bisa diunduh tamu (halaman login) maupun user login; route admin panduan.download terpisah
Route::get('panduan/unduh/{id_panduan}', [PanduanPublikController::class, 'unduh'])
    ->whereUuid('id_panduan')
    ->middleware('throttle:public-download')
    ->name('panduan.unduh');

Route::get('ptpeserta', [PtpesertaController::class, 'index']);
Route::get('ptpeserta/listdata', [PtpesertaController::class, 'listdata'])->name('ptpeserta.listdata');
Route::get('ptpeserta/listdataserver', [PtpesertaController::class, 'listdataserver'])->name('ptpeserta.listdataserver');

Route::middleware(['auth', 'role:admin'])->group(function () {
    Route::get('user',[UserController::class, 'index']);
    Route::get('user/listdata', [UserController::class, 'listdata']);
    Route::get('user/listdataserver', [UserController::class, 'listdataserver'])->name('user.listdataserver');
    Route::get('user/getdatamember', [UserController::class, 'getdatamember']);
    Route::put('user/insert', [UserController::class, 'insert']);
    Route::get('user/adduser', [UserController::class, 'adduser']);
    Route::put('user/insertuser', [UserController::class, 'insertuser']);
    Route::get('user/edit/{id}', [UserController::class, 'edit']);
    Route::put('user/updateuser', [UserController::class, 'updateuser']);
    Route::put('user/destroy', [UserController::class, 'destroy'])->middleware('throttle:sensitive');

    Route::get('user/adduserpt', [UserController::class, 'adduserpt']);
    Route::put('user/insertuserpt', [UserController::class, 'insertuserpt']);
    Route::get('user/edituserpt/{id}', [UserController::class, 'edituserpt']);
    Route::put('user/updateuserpt', [UserController::class, 'updateuserpt']);
    Route::get('user/adduserkepala', [UserController::class, 'adduserkepala']);
    Route::put('user/insertuserkepala', [UserController::class, 'insertuserkepala'])->middleware('throttle:sensitive');
    Route::get('user/edituserkepala/{id}', [UserController::class, 'edituserkepala']);
    Route::put('user/updateuserkepala', [UserController::class, 'updateuserkepala'])->middleware('throttle:sensitive');
    Route::get('user/export', [UserController::class, 'export'])->middleware('throttle:3,1')->name('user.export');
    Route::get('user/bulk-edit', [UserController::class, 'bulkEdit']);
    Route::put('user/bulk-update', [UserController::class, 'bulkUpdate']);
    Route::put('user/bulk-destroy', [UserController::class, 'bulkDestroy'])->middleware('throttle:sensitive');
    Route::post('user/export-selected', [UserController::class, 'exportSelected'])->middleware('throttle:3,1')->name('user.export-selected');

    Route::get('dpl', [DplController::class, 'index']);
    Route::get('dpl/listdata', [DplController::class, 'listdata'])->name('dpl.listdata');
    Route::get('dpl/listdataserver', [DplController::class, 'listdataserver'])->name('dpl.listdataserver');
    Route::get('dpl/import', [DplController::class, 'import']);
    Route::put('dpl/prosesimport', [DplController::class, 'prosesimport'])->middleware('throttle:sensitive');
    Route::put('dpl/destroy', [DplController::class, 'destroy'])->middleware('throttle:sensitive');
    Route::get('dpl/edit/{id}', [DplController::class, 'edit'])->whereUuid('id');
    Route::put('dpl/update', [DplController::class, 'update']);
    Route::get('dpl/bulk-edit', [DplController::class, 'bulkEdit']);
    Route::put('dpl/bulk-update', [DplController::class, 'bulkUpdate']);
    Route::put('dpl/bulk-destroy', [DplController::class, 'bulkDestroy'])->middleware('throttle:sensitive');
    Route::get('dpl/export', [DplController::class, 'export'])->middleware('throttle:3,1')->name('dpl.export');
    Route::post('dpl/export-selected', [DplController::class, 'exportSelected'])->middleware('throttle:3,1')->name('dpl.export-selected');

    Route::get('mahasiswa', [MahasiswaController::class, 'index']);
    Route::get('mahasiswa/listdata', [MahasiswaController::class, 'listdata'])->name('mahasiswa.listdata');
    Route::get('mahasiswa/listdataserver', [MahasiswaController::class, 'listdataserver'])->name('mahasiswa.listdataserver');
    Route::get('mahasiswa/import', [MahasiswaController::class, 'import']);
    Route::put('mahasiswa/prosesimport', [MahasiswaController::class, 'prosesimport'])->middleware('throttle:sensitive');
    Route::put('mahasiswa/destroy', [MahasiswaController::class, 'destroy'])->middleware('throttle:sensitive');
    Route::get('mahasiswa/edit/{id}', [MahasiswaController::class, 'edit'])->whereUuid('id');
    Route::put('mahasiswa/update', [MahasiswaController::class, 'update']);
    Route::get('mahasiswa/bulk-edit', [MahasiswaController::class, 'bulkEdit']);
    Route::put('mahasiswa/bulk-update', [MahasiswaController::class, 'bulkUpdate']);
    Route::put('mahasiswa/bulk-destroy', [MahasiswaController::class, 'bulkDestroy'])->middleware('throttle:sensitive');
    Route::get('mahasiswa/export', [MahasiswaController::class, 'export'])->middleware('throttle:3,1')->name('mahasiswa.export');
    Route::post('mahasiswa/export-selected', [MahasiswaController::class, 'exportSelected'])->middleware('throttle:3,1')->name('mahasiswa.export-selected');

    Route::get('kategori-kegiatan', [KategoriKegiatanController::class, 'index']);
    Route::get('kategori-kegiatan/listdata', [KategoriKegiatanController::class, 'listdata'])->name('kategori-kegiatan.listdata');
    Route::get('kategori-kegiatan/listdataserver', [KategoriKegiatanController::class, 'listdataserver'])->name('kategori-kegiatan.listdataserver');
    Route::get('kategori-kegiatan/tambah', [KategoriKegiatanController::class, 'tambah']);
    Route::put('kategori-kegiatan/insert', [KategoriKegiatanController::class, 'insert']);
    Route::get('kategori-kegiatan/edit/{id_kategori}', [KategoriKegiatanController::class, 'edit']);
    Route::put('kategori-kegiatan/update', [KategoriKegiatanController::class, 'update']);
    Route::put('kategori-kegiatan/destroy', [KategoriKegiatanController::class, 'destroy']);
    Route::get('kategori-kegiatan/export', [KategoriKegiatanController::class, 'export'])->middleware('throttle:3,1')->name('kategori-kegiatan.export');


    //semua route dalam grup ini hanya bisa diakses oleh operator

    // Modul legacy: diganti admlogkegiatan; link export lama tetap redirect
    Route::redirect('admlogharian', 'admlogkegiatan');
    Route::get('admlogharian/export', [AdmlogharianController::class, 'export'])->middleware('throttle:3,1');

    Route::get('pjdesa', [PjdesaController::class, 'index']);
    Route::get('pjdesa/listdata', [PjdesaController::class, 'listdata'])->name('pjdesa.listdata');
    Route::get('pjdesa/listdataserver', [PjdesaController::class, 'listdataserver'])->name('pjdesa.listdataserver');
    Route::put('pjdesa/destroy', [PjdesaController::class, 'destroy']);

    Route::get('lokasiprogram', [LokasiprogramController::class, 'index']);
    Route::get('lokasiprogram/listdata', [LokasiprogramController::class, 'listdata'])->name('lokasiprogram.listdata');
    Route::get('lokasiprogram/listdataserver', [LokasiprogramController::class, 'listdataserver'])->name('lokasiprogram.listdataserver');
    Route::get('lokasiprogram/tambah', [LokasiprogramController::class, 'tambah']);
    Route::put('lokasiprogram/insert', [LokasiprogramController::class, 'insert']);
    Route::get('lokasiprogram/edit/{id}', [LokasiprogramController::class, 'edit']);
    Route::put('lokasiprogram/update', [LokasiprogramController::class, 'update']);
    Route::put('lokasiprogram/destroy', [LokasiprogramController::class, 'destroy']);

    Route::get('panduan', [PanduanController::class, 'index']);
    Route::get('panduan/listdata', [PanduanController::class, 'listdata'])->name('panduan.listdata');
    Route::get('panduan/listdataserver', [PanduanController::class, 'listdataserver'])->name('panduan.listdataserver');
    Route::get('panduan/tambah', [PanduanController::class, 'tambah']);
    Route::put('panduan/insert', [PanduanController::class, 'insert']);
    Route::get('panduan/edit/{id_panduan}', [PanduanController::class, 'edit'])->whereUuid('id_panduan');
    Route::put('panduan/update', [PanduanController::class, 'update']);
    Route::put('panduan/destroy', [PanduanController::class, 'destroy']);
    Route::get('panduan/download/{id_panduan}', [PanduanController::class, 'download'])->whereUuid('id_panduan')->name('panduan.download');

    Route::get('laptugasakhir', [LaptugasakhirController::class, 'index']);
    Route::get('laptugasakhir/listdata', [LaptugasakhirController::class, 'listdata'])->name('laptugasakhir.listdata');
    Route::get('laptugasakhir/listdataserver', [LaptugasakhirController::class, 'listdataserver'])->name('laptugasakhir.listdataserver');
    Route::get('laptugasakhir/export', [LaptugasakhirController::class, 'export'])->middleware('throttle:3,1');

    Route::get('admstructureform', [AdmstructureformController::class, 'index']);
    Route::get('admstructureform/listdata', [AdmstructureformController::class, 'listdata'])->name('admstructureform.listdata');
    Route::get('admstructureform/listdataserver', [AdmstructureformController::class, 'listdataserver'])->name('admstructureform.listdataserver');
    Route::get('admstructureform/export', [AdmstructureformController::class, 'export'])->middleware('throttle:3,1');

    Route::get('admfreeform', [AdmfreeformController::class, 'index']);
    Route::get('admfreeform/listdata', [AdmfreeformController::class, 'listdata'])->name('admfreeform.listdata');
    Route::get('admfreeform/listdataserver', [AdmfreeformController::class, 'listdataserver'])->name('admfreeform.listdataserver');
    Route::get('admfreeform/export', [AdmfreeformController::class, 'export'])->middleware('throttle:3,1');

    Route::get('admevaluasikegiatan/tambah', [AdmevaluasikegiatanController::class, 'tambah'])->name('admevaluasikegiatan.tambah');
    Route::put('admevaluasikegiatan/insert', [AdmevaluasikegiatanController::class, 'insert']);
    Route::get('admevaluasikegiatan/edit/{id_evaluasi}', [AdmevaluasikegiatanController::class, 'edit'])->name('admevaluasikegiatan.edit');
    Route::put('admevaluasikegiatan/update', [AdmevaluasikegiatanController::class, 'update']);
    Route::get('admevaluasikegiatan/pertanyaanevaluasi', [AdmevaluasikegiatanController::class, 'pertanyaanevaluasi'])->name('admevaluasikegiatan.pertanyaanevaluasi');
    Route::get('admevaluasikegiatan/pertanyaanevaluasilistdata', [AdmevaluasikegiatanController::class, 'pertanyaanevaluasilistdata'])->name('admevaluasikegiatan.pertanyaanevaluasilistdata');
    Route::get('admevaluasikegiatan/pertanyaanevaluasiserver', [AdmevaluasikegiatanController::class, 'pertanyaanevaluasiserver'])->name('admevaluasikegiatan.pertanyaanevaluasiserver');
    Route::put('admevaluasikegiatan/pertanyaanevaluasi/destroy', [AdmevaluasikegiatanController::class, 'destroy'])->name('admevaluasikegiatan.pertanyaanevaluasi.destroy');

});

// FAQ: policy (403 untuk non-admin), sengaja di luar group role:admin yang me-redirect
Route::middleware(['auth', 'can:viewAny,'.\App\Models\Faq::class])->group(function () {
    Route::get('faq', [FaqController::class, 'index'])->name('faq.index');
    Route::get('faq/listdata', [FaqController::class, 'listdata'])->name('faq.listdata');
    Route::get('faq/listdataserver', [FaqController::class, 'listdataserver'])->name('faq.listdataserver');
    Route::get('faq/tambah', [FaqController::class, 'tambah'])->name('faq.tambah');
    Route::put('faq/insert', [FaqController::class, 'insert'])->name('faq.insert');
    Route::get('faq/edit/{id}', [FaqController::class, 'edit'])->whereNumber('id')->name('faq.edit');
    Route::put('faq/update', [FaqController::class, 'update'])->name('faq.update');
    Route::put('faq/destroy', [FaqController::class, 'destroy'])->middleware('throttle:sensitive')->name('faq.destroy');
});

// Bimbingan mahasiswa: admin & pt melihat (Dplmentoring::visibleTo), hanya admin mengelola; policy membalas 403
Route::middleware(['auth', 'can:viewAny,'.\App\Models\Dplmentoring::class])->group(function () {
    Route::get('admmentoring', [AdmmentoringController::class, 'index'])->name('admmentoring.index');
    Route::get('admmentoring/listdata', [AdmmentoringController::class, 'listdata'])->name('admmentoring.listdata');
    Route::get('admmentoring/listdataserver', [AdmmentoringController::class, 'listdataserver'])->name('admmentoring.listdataserver');
    Route::get('admmentoring/mahasiswa/{id_dpl}', [AdmmentoringController::class, 'mahasiswa'])->whereUuid('id_dpl')->name('admmentoring.mahasiswa');
});

Route::middleware(['auth', 'can:manage,'.\App\Models\Dplmentoring::class])->group(function () {
    Route::get('admmentoring/tambah', [AdmmentoringController::class, 'tambah'])->name('admmentoring.tambah');
    Route::get('admmentoring/kandidat/{id_dpl}', [AdmmentoringController::class, 'kandidat'])->whereUuid('id_dpl')->name('admmentoring.kandidat');
    Route::put('admmentoring/insert', [AdmmentoringController::class, 'insert'])->name('admmentoring.insert');
    Route::put('admmentoring/destroy', [AdmmentoringController::class, 'destroy'])->middleware('throttle:sensitive')->name('admmentoring.destroy');
});

// Master wilayah: admin & pemda dapat mengelola kecamatan dan desa
Route::middleware(['auth', 'role:admin,pemda'])->group(function () {
    Route::get('kecamatan', [KecamatanController::class, 'index']);
    Route::get('kecamatan/listdata', [KecamatanController::class, 'listdata'])->name('kecamatan.listdata');
    Route::get('kecamatan/listdataserver', [KecamatanController::class, 'listdataserver'])->name('kecamatan.listdataserver');
    Route::get('kecamatan/tambah', [KecamatanController::class, 'tambah']);
    Route::put('kecamatan/insert', [KecamatanController::class, 'insert']);
    Route::get('kecamatan/edit/{id_kecamatan}', [KecamatanController::class, 'edit']);
    Route::put('kecamatan/update', [KecamatanController::class, 'update']);
    Route::put('kecamatan/destroy', [KecamatanController::class, 'destroy']);

    Route::get('desa', [DesaController::class, 'index']);
    Route::get('desa/listdata', [DesaController::class, 'listdata'])->name('desa.listdata');
    Route::get('desa/listdataserver', [DesaController::class, 'listdataserver'])->name('desa.listdataserver');
    Route::get('desa/tambah', [DesaController::class, 'tambah']);
    Route::put('desa/insert', [DesaController::class, 'insert']);
    Route::get('desa/edit/{id_desa}', [DesaController::class, 'edit']);
    Route::put('desa/update', [DesaController::class, 'update']);
    Route::put('desa/destroy', [DesaController::class, 'destroy']);
});

// Profil desa: semua role dapat melihat; admin & pemda dapat mengelola
Route::middleware(['auth', 'role:admin,kepala,pemda,pt,dpl,mahasiswa', 'user.guard'])->group(function () {
    Route::get('desaprofile', [DesaprofileController::class, 'index']);
    Route::get('desaprofile/listdata', [DesaprofileController::class, 'listdata'])->name('desaprofile.listdata');
    Route::get('desaprofile/listdataserver', [DesaprofileController::class, 'listdataserver'])->name('desaprofile.listdataserver');
});

Route::middleware(['auth', 'role:admin,pemda'])->group(function () {
    Route::get('desaprofile/tambah', [DesaprofileController::class, 'tambah']);
    Route::put('desaprofile/insert', [DesaprofileController::class, 'insert']);
    Route::get('desaprofile/edit/{id_profile}', [DesaprofileController::class, 'edit']);
    Route::put('desaprofile/update', [DesaprofileController::class, 'update']);
    Route::put('desaprofile/destroy', [DesaprofileController::class, 'destroy']);
});

// Kontak Pelaksana Program per kecamatan: admin, kepala, pt, dpl dapat melihat; hanya admin dapat mengelola
Route::middleware(['auth', 'role:admin,kepala,pt,dpl'])->group(function () {
    Route::get('picdlh', [PicdlhController::class, 'index']);
    Route::get('picdlh/listdata', [PicdlhController::class, 'listdata'])->name('picdlh.listdata');
    Route::get('picdlh/listdataserver', [PicdlhController::class, 'listdataserver'])->name('picdlh.listdataserver');
});

Route::middleware(['auth', 'role:admin'])->group(function () {
    Route::get('picdlh/tambah', [PicdlhController::class, 'tambah']);
    Route::put('picdlh/insert', [PicdlhController::class, 'insert']);
    Route::get('picdlh/edit/{id_pic_dlh}', [PicdlhController::class, 'edit']);
    Route::put('picdlh/update', [PicdlhController::class, 'update']);
    Route::put('picdlh/destroy', [PicdlhController::class, 'destroy']);
});

// Hasil evaluasi yang juga dipantau kepala (read-only lewat KepalaReadOnly)
Route::middleware(['auth', 'role:admin,kepala,pemda'])->group(function () {
    Route::get('admevaluasikegiatan', [AdmevaluasikegiatanController::class, 'index']);
    Route::get('admevaluasikegiatan/hasilevaluasi', [AdmevaluasikegiatanController::class, 'hasilevaluasi'])->name('admevaluasikegiatan.hasilevaluasi');
    Route::get('admevaluasikegiatan/listdataserver', [AdmevaluasikegiatanController::class, 'listdataserver'])->name('admevaluasikegiatan.listdataserver');
});

// Sync & tambah master Perguruan Tinggi (PDDIKTI): admin only
Route::middleware(['auth', 'role:admin'])->group(function () {
    Route::put('perguruantinggi/getdata', [PerguruantinggiController::class, 'getdata'])->middleware('throttle:sensitive');
    Route::get('perguruantinggi/tambah', [PerguruantinggiController::class, 'tambah']);
    Route::put('perguruantinggi/insert', [PerguruantinggiController::class, 'insert'])->middleware('throttle:sensitive');
});

Route::middleware(['auth', 'role:dpl,admin,pt,kepala,pemda'])->group(function () {
    Route::get('perguruantinggi', [PerguruantinggiController::class, 'index']);
    Route::get('perguruantinggi/listdata', [PerguruantinggiController::class, 'listdata'])->name('perguruantinggi.listdata');
    Route::get('perguruantinggi/listdataserver', [PerguruantinggiController::class, 'listdataserver'])->name('perguruantinggi.listdataserver');;

    Route::get('admlogkegiatan', [AdmlogkegiatanController::class, 'index']);
    Route::get('admlogkegiatan/listdatagroup', [AdmlogkegiatanController::class, 'listdatagroup'])->name('admlogkegiatan.listdatagroup');
    Route::get('admlogkegiatan/listdatagrouping', [AdmlogkegiatanController::class, 'listdatagrouping'])->name('admlogkegiatan.listdatagrouping');
    Route::get('admlogkegiatan/listdata/{email}', [AdmlogkegiatanController::class, 'listdata'])->name('admlogkegiatan.listdata');
    Route::get('admlogkegiatan/listdataserver/{email}', [AdmlogkegiatanController::class, 'listdataserver'])->name('admlogkegiatan.listdataserver');
    Route::get('admlogkegiatan/export/{email}', [AdmlogkegiatanController::class, 'export'])->middleware('throttle:3,1');

    Route::get('admlogbulanan', [AdmlogbulananController::class, 'index']);
    Route::get('admlogbulanan/listdatagroup', [AdmlogbulananController::class, 'listdatagroup'])->name('admlogbulanan.listdatagroup');
    Route::get('admlogbulanan/listdatagrouping', [AdmlogbulananController::class, 'listdatagrouping'])->name('admlogbulanan.listdatagrouping');
    Route::get('admlogbulanan/listdata/{email}', [AdmlogbulananController::class, 'listdata'])->name('admlogbulanan.listdata');
    Route::get('admlogbulanan/listdataserver/{email}', [AdmlogbulananController::class, 'listdataserver'])->name('admlogbulanan.listdataserver');
    Route::get('admlogbulanan/export/{email}', [AdmlogbulananController::class, 'export'])->middleware('throttle:3,1');
    Route::get('admlogbulanan/formpenilaian/{id}', [AdmlogbulananController::class, 'formpenilaian']);
    Route::put('admlogbulanan/updatenilai', [AdmlogbulananController::class, 'updatenilai']);

    Route::get('admlogkehadiran', [AdmlogkehadiranController::class, 'index']);
    Route::get('admlogkehadiran/listdatagroup', [AdmlogkehadiranController::class, 'listdatagroup'])->name('admlogkehadiran.listdatagroup');
    Route::get('admlogkehadiran/listdatagrouping', [AdmlogkehadiranController::class, 'listdatagrouping'])->name('admlogkehadiran.listdatagrouping');
    Route::get('admlogkehadiran/listdata/{email}', [AdmlogkehadiranController::class, 'listdata'])->name('admlogkehadiran.listdata');
    Route::get('admlogkehadiran/listdataserver/{email}', [AdmlogkehadiranController::class, 'listdataserver'])->name('admlogkehadiran.listdataserver');
    Route::get('admlogkehadiran/export/{email}', [AdmlogkehadiranController::class, 'export'])->middleware('throttle:3,1');

});

Route::middleware(['auth', 'role:dpl,admin,pt,kepala,pemda'])->group(function () {
    Route::get('lapcapaiankegiatan', [LapcapaiankegiatanController::class, 'index']);
    Route::get('lapcapaiankegiatan/listdata', [LapcapaiankegiatanController::class, 'listdata'])->name('lapcapaiankegiatan.listdata');
    Route::get('lapcapaiankegiatan/listdataserver', [LapcapaiankegiatanController::class, 'listdataserver'])->middleware('throttle:60,1')->name('lapcapaiankegiatan.listdataserver');
    Route::get('lapcapaiankegiatan/export', [LapcapaiankegiatanController::class, 'export'])->middleware('throttle:3,1');
});

// Log bulanan DPL: admin semua, pt hanya DPL miliknya (Dpl::visibleTo)
Route::middleware(['auth', 'role:admin,pt'])->group(function () {
    Route::get('admlaporandpl', [AdmlaporandplController::class, 'index']);
    Route::get('admlaporandpl/listdatagroup', [AdmlaporandplController::class, 'listdatagroup'])->name('admlaporandpl.listdatagroup');
    Route::get('admlaporandpl/listdatagrouping', [AdmlaporandplController::class, 'listdatagrouping'])->name('admlaporandpl.listdatagrouping');
    Route::get('admlaporandpl/listdata/{email}', [AdmlaporandplController::class, 'listdata'])->name('admlaporandpl.listdata');
    Route::get('admlaporandpl/listdataserver/{email}', [AdmlaporandplController::class, 'listdataserver'])->name('admlaporandpl.listdataserver');
    Route::get('admlaporandpl/export/{email}', [AdmlaporandplController::class, 'export'])->middleware('throttle:3,1');
});

Route::middleware(['auth', 'role:admin,pt,kepala,pemda'])->group(function () {
    Route::get('dashboard-pengurangan-sampah', [PenguranganSampahDashboardController::class, 'index'])->name('dashboard-pengurangan-sampah');
    Route::get('rekapsampah', [RekapsampahController::class, 'index'])->name('rekapsampah');
    Route::get('rekapsampah/listdataserver', [RekapsampahController::class, 'listdataserver'])->name('rekapsampah.listdataserver');
});

// Rencana Kerja PT: pt kelola miliknya, admin edit/hapus semua, role lain lihat; aksi dijaga RencanaKerjaPolicy
Route::middleware(['auth', 'role:admin,pt,kepala,pemda,dpl,mahasiswa', 'user.guard'])->group(function () {
    Route::get('rencanakerja', [RencanaKerjaController::class, 'index'])->name('rencanakerja');
    Route::get('rencanakerja/listdata', [RencanaKerjaController::class, 'listdata'])->name('rencanakerja.listdata');
    Route::get('rencanakerja/listdataserver', [RencanaKerjaController::class, 'listdataserver'])->name('rencanakerja.listdataserver');
    Route::get('rencanakerja/tambah', [RencanaKerjaController::class, 'tambah'])->name('rencanakerja.tambah');
    Route::put('rencanakerja/insert', [RencanaKerjaController::class, 'insert'])->name('rencanakerja.insert');
    Route::get('rencanakerja/edit/{id_rencana_kerja}', [RencanaKerjaController::class, 'edit'])->whereUuid('id_rencana_kerja')->name('rencanakerja.edit');
    Route::put('rencanakerja/update', [RencanaKerjaController::class, 'update'])->name('rencanakerja.update');
    Route::put('rencanakerja/destroy', [RencanaKerjaController::class, 'destroy'])->middleware('throttle:sensitive')->name('rencanakerja.destroy');
    Route::get('rencanakerja/view/{id_rencana_kerja}', [RencanaKerjaController::class, 'view'])->whereUuid('id_rencana_kerja')->name('rencanakerja.view');
});

// Export rencanakerja: admin saja
Route::middleware(['auth', 'role:admin', 'user.guard'])->group(function () {
    Route::get('rencanakerja/export', [RencanaKerjaController::class, 'export'])->middleware('throttle:3,1')->name('rencanakerja.export');
});

// Realisasi Kerja PT: pt kelola miliknya, admin edit/hapus semua, role lain lihat; aksi dijaga RealisasiKerjaPolicy
Route::middleware(['auth', 'role:admin,pt,kepala,pemda,dpl,mahasiswa', 'user.guard'])->group(function () {
    Route::get('realisasikerja', [RealisasiKerjaController::class, 'index'])->name('realisasikerja');
    Route::get('realisasikerja/listdata', [RealisasiKerjaController::class, 'listdata'])->name('realisasikerja.listdata');
    Route::get('realisasikerja/listdataserver', [RealisasiKerjaController::class, 'listdataserver'])->name('realisasikerja.listdataserver');
    Route::get('realisasikerja/tambah', [RealisasiKerjaController::class, 'tambah'])->name('realisasikerja.tambah');
    Route::put('realisasikerja/insert', [RealisasiKerjaController::class, 'insert'])->name('realisasikerja.insert');
    Route::get('realisasikerja/edit/{id_realisasi_kerja}', [RealisasiKerjaController::class, 'edit'])->whereUuid('id_realisasi_kerja')->name('realisasikerja.edit');
    Route::put('realisasikerja/update', [RealisasiKerjaController::class, 'update'])->name('realisasikerja.update');
    Route::put('realisasikerja/destroy', [RealisasiKerjaController::class, 'destroy'])->middleware('throttle:sensitive')->name('realisasikerja.destroy');
    Route::get('realisasikerja/view/{id_realisasi_kerja}', [RealisasiKerjaController::class, 'view'])->whereUuid('id_realisasi_kerja')->name('realisasikerja.view');
});

// Export realisasikerja: admin saja
Route::middleware(['auth', 'role:admin', 'user.guard'])->group(function () {
    Route::get('realisasikerja/export', [RealisasiKerjaController::class, 'export'])->middleware('throttle:3,1')->name('realisasikerja.export');
});

// Pelaksanaan KKN: PT kelola miliknya (dicari dari email login, tanpa id dari klien); aksi dijaga PelaksanaanKknPolicy
Route::middleware(['auth', 'role:pt'])->group(function () {
    Route::put('pelaksanaankkn/simpan', [PelaksanaanKknController::class, 'simpan'])->name('pelaksanaankkn.simpan');
    Route::put('pelaksanaankkn/destroy', [PelaksanaanKknController::class, 'destroy'])->middleware('throttle:sensitive')->name('pelaksanaankkn.destroy');
});

// Daftar pelaksanaan KKN semua PT: read-only
Route::middleware(['auth', 'role:admin,kepala,pemda'])->group(function () {
    Route::get('pelaksanaankkn', [PelaksanaanKknController::class, 'index'])->name('pelaksanaankkn');
    Route::get('pelaksanaankkn/listdata', [PelaksanaanKknController::class, 'listdata'])->name('pelaksanaankkn.listdata');
    Route::get('pelaksanaankkn/listdataserver', [PelaksanaanKknController::class, 'listdataserver'])->middleware('throttle:60,1')->name('pelaksanaankkn.listdataserver');
    Route::get('pelaksanaankkn/export', [PelaksanaanKknController::class, 'export'])->middleware('throttle:3,1')->name('pelaksanaankkn.export');
});

Route::middleware(['auth', 'role:admin,kepala,pemda'])->group(function () {
    Route::get('rekapsampah/export', [RekapsampahController::class, 'export'])->middleware('throttle:3,1')->name('rekapsampah.export');
    Route::get('capaian-kpi', [CapaianKpiController::class, 'index'])->name('capaian-kpi');
    Route::get('capaian-kpi/export', [CapaianKpiController::class, 'export'])->middleware('throttle:3,1')->name('capaian-kpi.export');
    // Prefix sendiri: tanpa prefix, hitungan throttle digabung dengan export (3/menit)
    Route::get('capaian-kpi/belum-diatur', [CapaianKpiController::class, 'belumDiatur'])->middleware('throttle:60,1,kpi-belum-diatur')->name('capaian-kpi.belum-diatur');
    Route::get('capaian-kpi/detail', [CapaianKpiController::class, 'detail'])->middleware('throttle:60,1')->name('capaian-kpi.detail');
});

// Export Capaian Program (Laporan Kegiatan dashboard): khusus admin
Route::middleware(['auth', 'role:admin'])->group(function () {
    Route::get('dashboard-pengurangan-sampah/export-capaian', CapaianProgramExportController::class)->middleware('throttle:3,1')->name('dashboard-pengurangan-sampah.export-capaian');
});

Route::middleware(['auth', 'role:dpl,pt,kepala,pemda'])->group(function () {
    Route::get('dpllaporan', [DpllaporanController::class, 'index']);
    Route::get('dpllaporan/listdata', [DpllaporanController::class, 'listdata']);
    Route::post('dpllaporan/tambah', [DpllaporanController::class, 'tambah'])->name('dpllaporan.tambah');
    Route::put('dpllaporan/insert', [DpllaporanController::class, 'insert']);
    Route::put('dpllaporan/destroy', [DpllaporanController::class, 'destroy']);

    Route::get('dplmentoring', [DplmentoringController::class, 'index']);
    Route::get('dplmentoring/listdata', [DplmentoringController::class, 'listdata'])->name('dplmentoring.listdata');
    Route::get('dplmentoring/listdataserver', [DplmentoringController::class, 'listdataserver'])->name('dplmentoring.listdataserver');
    // Export mahasiswa bimbingan: khusus dpl (scope ofDpl)
    Route::get('dplmentoring/export', [DplmentoringController::class, 'export'])->middleware(['role:dpl', 'throttle:3,1'])->name('dplmentoring.export');
    Route::get('dplmentoring/tambah', [DplmentoringController::class, 'tambah']);
    Route::put('dplmentoring/insert', [DplmentoringController::class, 'insert']);
    Route::put('dplmentoring/destroy/{id_mentoring}', [DplmentoringController::class, 'destroy']);
    Route::get('dplmentoring/rekapnilai/{email}', [DplmentoringController::class, 'rekapnilai']);
    Route::get('dplmentoring/nilaifreeform/{id_mahasiswa}', [DplmentoringController::class, 'nilaifreeform']);
    Route::get('dplmentoring/nilaikonversi/{id_mahasiswa}', [DplmentoringController::class, 'nilaikonversi']);
    Route::get('dplmentoring/freeform/{id_mahasiswa}', [DplmentoringController::class, 'freeform']);

    Route::get('dplfreeform', [DplfreeformController::class, 'index']);
    Route::get('dplfreeform/listdata', [DplfreeformController::class, 'listdata'])->name('dplfreeform.listdata');
    Route::get('dplfreeform/listdataserver', [DplfreeformController::class, 'listdataserver'])->name('dplfreeform.listdataserver');
    Route::get('dplfreeform/tambah', [DplfreeformController::class, 'tambah']);
    Route::put('dplfreeform/insert', [DplfreeformController::class, 'insert']);
    Route::get('dplfreeform/edit/{id_freeform}', [DplfreeformController::class, 'edit']);
    Route::put('dplfreeform/update', [DplfreeformController::class, 'update']);
    Route::put('dplfreeform/destroy', [DplfreeformController::class, 'destroy']);

    Route::get('dpllaptugasakhir', [DpllaptugasakhirController::class, 'index']);
    Route::get('dpllaptugasakhir/listdata', [DpllaptugasakhirController::class, 'listdata'])->name('dpllaptugasakhir.listdata');
    Route::get('dpllaptugasakhir/listdataserver', [DpllaptugasakhirController::class, 'listdataserver'])->name('dpllaptugasakhir.listdataserver');
    Route::put('dpllaptugasakhir/nilai', [DpllaptugasakhirController::class, 'nilai']);
    // Per-role scope in BuildsTugasakhirTable (dpl: mentored, pt: own PT)
    Route::get('dpllaptugasakhir/export', [DpllaptugasakhirController::class, 'export'])->middleware('throttle:3,1');
});

// Konversi nilai tidak untuk kepala
Route::middleware(['auth', 'role:dpl,pt'])->group(function () {
    Route::get('dplkonversinilai', [DplkonversinilaiController::class, 'index']);
    Route::get('dplkonversinilai/listdata', [DplkonversinilaiController::class, 'listdata'])->name('dplkonversinilai.listdata');
    Route::get('dplkonversinilai/listdataserver', [DplkonversinilaiController::class, 'listdataserver'])->name('dplkonversinilai.listdataserver');
    Route::get('dplkonversinilai/tambah', [DplkonversinilaiController::class, 'tambah']);
    Route::put('dplkonversinilai/insert', [DplkonversinilaiController::class, 'insert']);
    Route::get('dplkonversinilai/edit/{id_konversi}', [DplkonversinilaiController::class, 'edit']);
    Route::put('dplkonversinilai/update', [DplkonversinilaiController::class, 'update']);
    Route::put('dplkonversinilai/destroy', [DplkonversinilaiController::class, 'destroy']);
});

// Kehadiran & log harian: hanya mahasiswa
Route::middleware(['auth', 'role:mahasiswa', 'user.guard'])->group(function () {
    Route::get('logkehadiran', [LogkehadiranController::class, 'index']);
    Route::get('logkehadiran/listdata', [LogkehadiranController::class, 'listdata'])->name('logkehadiran.listdata');
    Route::get('logkehadiran/listdataserver', [LogkehadiranController::class, 'listdataserver'])->name('logkehadiran.listdataserver');
    Route::get('logkehadiran/tambah', [LogkehadiranController::class, 'tambah']);
    Route::put('logkehadiran/insert', [LogkehadiranController::class, 'insert']);
    Route::get('logkehadiran/tambahizin', [LogkehadiranController::class, 'tambahizin']);
    Route::put('logkehadiran/insertizin', [LogkehadiranController::class, 'insertizin']);
    Route::get('logkehadiran/export', [LogkehadiranController::class, 'export'])->middleware('throttle:3,1');
    //semua route dalam grup ini hanya bisa diakses siswa

    Route::get('logkegiatan', [LogkegiatanController::class, 'index']);
    Route::get('logkegiatan/listdata', [LogkegiatanController::class, 'listdata'])->name('logkegiatan.listdata');
    Route::get('logkegiatan/listdataserver', [LogkegiatanController::class, 'listdataserver'])->name('logkegiatan.listdataserver');
    Route::get('logkegiatan/tambah', [LogkegiatanController::class, 'tambah']);
    Route::put('logkegiatan/insert', [LogkegiatanController::class, 'insert']);
    Route::get('logkegiatan/edit/{id_log}', [LogkegiatanController::class, 'edit']);
    Route::put('logkegiatan/update', [LogkegiatanController::class, 'update']);
    Route::put('logkegiatan/destroy', [LogkegiatanController::class, 'destroy']);
});

Route::middleware(['auth', 'role:mahasiswa,pt', 'user.guard'])->group(function () {
    Route::get('capaiankegiatan', [CapaianKegiatanController::class, 'index']);
    Route::get('capaiankegiatan/listdata', [CapaianKegiatanController::class, 'listdata'])->name('capaiankegiatan.listdata');
    Route::get('capaiankegiatan/listdataserver', [CapaianKegiatanController::class, 'listdataserver'])->name('capaiankegiatan.listdataserver');
    Route::get('capaiankegiatan/tambah', [CapaianKegiatanController::class, 'tambah']);
    Route::put('capaiankegiatan/insert', [CapaianKegiatanController::class, 'insert']);
    Route::get('capaiankegiatan/edit/{id_capaian}', [CapaianKegiatanController::class, 'edit']);
    Route::put('capaiankegiatan/update', [CapaianKegiatanController::class, 'update']);
    Route::put('capaiankegiatan/destroy', [CapaianKegiatanController::class, 'destroy'])->middleware('throttle:sensitive');
    Route::get('capaiankegiatan/export', [CapaianKegiatanController::class, 'export'])->middleware('throttle:3,1');

    Route::get('logbulanan', [LogbulananController::class, 'index']);
    Route::post('logbulanan/tambah', [LogbulananController::class, 'tambah'])->name('logbulanan.tambah');
    Route::put('logbulanan/insert', [LogbulananController::class, 'insert']);
    Route::put('logbulanan/destroy', [LogbulananController::class, 'destroy']);
    Route::get('logbulanan/listdata', [LogbulananController::class, 'listdata']);

    Route::get('nilaifreeform', [NilaifreeformController::class, 'index']);
    Route::get('nilaifreeform/nilaikonversi', [NilaifreeformController::class, 'nilaikonversi']);
    Route::get('nilaifreeform/freeform', [NilaifreeformController::class, 'freeform']);
    //tugas akhir
    Route::get('tugasakhir', [TugasakhirController::class, 'index']);
    Route::get('tugasakhir/listdata', [TugasakhirController::class, 'listdata']);
    Route::get('tugasakhir/tambah', [TugasakhirController::class, 'tambah']);
    Route::put('tugasakhir/insert', [TugasakhirController::class, 'insert']);
    Route::get('tugasakhir/edit/{id_tugasakhir}', [TugasakhirController::class, 'edit']);
    Route::put('tugasakhir/update', [TugasakhirController::class, 'update']);
    Route::put('tugasakhir/destroy', [TugasakhirController::class, 'destroy']);
});

Route::middleware(['auth', 'role:admin,dpl,pt,kepala,pemda,mahasiswa', 'user.guard'])->group(function () {
    Route::get('pendataanpemilahan', [PendataanPemilahanSampahController::class, 'index'])->name('pendataanpemilahan.index');
    Route::get('pendataanpemilahan/listdata', [PendataanPemilahanSampahController::class, 'listdata']);
    Route::get('pendataanpemilahan/listdataserver', [PendataanPemilahanSampahController::class, 'listdataserver'])->name('pendataanpemilahan.listdataserver');
    Route::get('pendataanpemilahan/listdatagroup', [PendataanPemilahanSampahController::class, 'listdatagroup'])->name('pendataanpemilahan.listdatagroup');
    Route::get('pendataanpemilahan/listdatagrouping', [PendataanPemilahanSampahController::class, 'listdatagrouping'])->name('pendataanpemilahan.listdatagrouping');
    Route::get('pendataanpemilahan/listdata/{email}', [PendataanPemilahanSampahController::class, 'detail'])->name('pendataanpemilahan.listdata.mahasiswa');
    Route::get('pendataanpemilahan/listdataserver/{email}', [PendataanPemilahanSampahController::class, 'listdataserver'])->name('pendataanpemilahan.listdataserver.mahasiswa');
    Route::get('pendataanpemilahan/export/{email}', [PendataanPemilahanSampahController::class, 'export'])->middleware('throttle:3,1')->name('pendataanpemilahan.export.mahasiswa');
});

Route::middleware(['auth', 'role:mahasiswa', 'user.guard'])->group(function () {
    // Create dinonaktifkan: data baru diinput lewat Log Harian (logkegiatan/insert)
    // Route::get('pendataanpemilahan/tambah', [PendataanPemilahanSampahController::class, 'tambah']);
    // Route::put('pendataanpemilahan/insert', [PendataanPemilahanSampahController::class, 'insert']);
    Route::get('pendataanpemilahan/edit/{id_pendataan}', [PendataanPemilahanSampahController::class, 'edit']);
    Route::put('pendataanpemilahan/update', [PendataanPemilahanSampahController::class, 'update']);
    Route::put('pendataanpemilahan/destroy', [PendataanPemilahanSampahController::class, 'destroy']);
    Route::get('pendataanpemilahan/export', [PendataanPemilahanSampahController::class, 'export'])->middleware('throttle:3,1')->name('pendataanpemilahan.export');
});

// Export semua pendataan sampah penduduk; scope data per role di PendataanPemilahanLengkapExport
Route::middleware(['auth', 'role:dpl,pt', 'user.guard'])->group(function () {
    Route::get('pendataanpemilahan/export-semua', [PendataanPemilahanSampahController::class, 'exportSemua'])->middleware('throttle:3,1')->name('pendataanpemilahan.export.semua');
});

// Export log harian lengkap; scope data per role di LogHarianLengkapExport
Route::middleware(['auth', 'role:admin,kepala,pemda,pt,dpl,mahasiswa', 'user.guard'])->group(function () {
    Route::get('logharian/export', LogharianExportController::class)->middleware('throttle:3,1')->name('logharian.export');
});

// Export keseluruhan log bulanan & kehadiran (mahasiswa pakai export miliknya)
Route::middleware(['auth', 'role:admin,kepala,pemda,pt,dpl', 'user.guard'])->group(function () {
    Route::get('export/logbulanan', [LogExportController::class, 'logbulanan'])->middleware('throttle:3,1')->name('export.logbulanan');
    Route::get('export/logkehadiran', [LogExportController::class, 'logkehadiran'])->middleware('throttle:3,1')->name('export.logkehadiran');
});

Route::middleware(['auth', 'role:pt,kepala,pemda'])->group(function () {
    Route::get('ptevaluasikegiatan', [PtevaluasikegiatanController::class, 'index'])->name('ptevaluasikegiatan');
    Route::get('ptevaluasikegiatan/tambah', [PtevaluasikegiatanController::class, 'tambah'])->name('ptevaluasikegiatan.tambah');
    Route::put('ptevaluasikegiatan/insert', [PtevaluasikegiatanController::class, 'insert'])->name('ptevaluasikegiatan.insert');

    Route::get('ptmahasiswa', [PtmahasiswaController::class, 'index'])->name('ptmahasiswa');
    Route::get('ptmahasiswa/listdata', [PtmahasiswaController::class, 'listdata'])->name('ptmahasiswa.listdata');
    Route::get('ptmahasiswa/listdataserver', [PtmahasiswaController::class, 'listdataserver'])->name('ptmahasiswa.listdataserver');

    Route::get('ptdpl', [PtdplController::class, 'index'])->name('ptdpl');
    Route::get('ptdpl/listdata', [PtdplController::class, 'listdata'])->name('ptdpl.listdata');
    Route::get('ptdpl/listdataserver', [PtdplController::class, 'listdataserver'])->name('ptdpl.listdataserver');
});

// Data PIC/PJ perguruan tinggi, read-only untuk pemantau
Route::middleware(['auth', 'role:kepala,pemda'])->group(function () {
    Route::get('picpj', [PicpjController::class, 'index'])->name('picpj');
    Route::get('picpj/listdata', [PicpjController::class, 'listdata'])->name('picpj.listdata');
    Route::get('picpj/listdataserver', [PicpjController::class, 'listdataserver'])->name('picpj.listdataserver');
});

// Laporan akhir tidak untuk kepala
Route::middleware(['auth', 'role:pt'])->group(function () {
    Route::get('pttugasakhir', [PttugasakhirController::class, 'index'])->name('pttugasakhir');
    Route::get('pttugasakhir/listdata', [PttugasakhirController::class, 'listdata'])->name('pttugasakhir.listdata');
    Route::get('pttugasakhir/listdataserver', [PttugasakhirController::class, 'listdataserver'])->name('pttugasakhir.listdataserver');
    Route::get('pttugasakhir/export', [PttugasakhirController::class, 'export'])->middleware('throttle:3,1')->name('pttugasakhir.export');
    Route::get('ptpjdesa', [PtpjdesaController::class, 'index'])->name('ptpjdesa');
    Route::get('ptpjdesa/listdata', [PtpjdesaController::class, 'listdata'])->name('ptpjdesa.listdata');
    Route::get('ptpjdesa/listdataserver', [PtpjdesaController::class, 'listdataserver'])->name('ptpjdesa.listdataserver');
    Route::get('ptpjdesa/edit/{id_pjdesa}', [PtpjdesaController::class, 'edit'])->whereUuid('id_pjdesa')->name('ptpjdesa.edit');
    Route::put('ptpjdesa/update', [PtpjdesaController::class, 'update'])->name('ptpjdesa.update');
    Route::put('ptmahasiswa/setketua', [PtmahasiswaController::class, 'setKetua'])->middleware('throttle:sensitive')->name('ptmahasiswa.setketua');
    Route::put('ptmahasiswa/cabutketua', [PtmahasiswaController::class, 'cabutKetua'])->middleware('throttle:sensitive')->name('ptmahasiswa.cabutketua');
});
