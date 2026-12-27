<?php

use App\Http\Controllers\GoogleSignInController;
use App\Http\Controllers\ReferenceController;
use App\Http\Controllers\RujukanOsController;
use App\Http\Controllers\KadarOsController;
use App\Http\Controllers\PenggunaController;
use App\Http\Controllers\AksesPeruntukanController;
use App\Http\Controllers\KitaranController;
use App\Http\Controllers\BidaPeruntukanController;
use App\Http\Controllers\AnggaranController;
use App\Http\Middleware\EnsureAbmSession;
use App\Http\Middleware\EnsureReportingAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(Auth::check() ? 'home' : 'login'));
Route::get('/login', [GoogleSignInController::class, 'login'])->name('login');
Route::get('/auth/google', [GoogleSignInController::class, 'redirect'])->middleware('throttle:10,1')->name('google.redirect');
Route::get('/auth/google/callback', [GoogleSignInController::class, 'callback'])->middleware('throttle:20,1')->name('google.callback');
Route::post('/logout', [GoogleSignInController::class, 'logout'])->middleware('auth')->name('logout');
Route::middleware(['auth', EnsureAbmSession::class])->group(function () {
    Route::get('/analisis-bidaan', [\App\Http\Controllers\AnalisisBidaanController::class, 'index'])->middleware(EnsureReportingAccess::class.':analisis')->name('analysis.index');
    Route::post('/tahun-perbandingan', [\App\Http\Controllers\TahunPerbandinganController::class, 'store'])->middleware('throttle:30,1')->middleware(EnsureReportingAccess::class.':analisis')->name('comparison.preference');
    Route::get('/jana-laporan', [\App\Http\Controllers\JanaLaporanController::class, 'index'])->middleware(EnsureReportingAccess::class.':laporan')->name('reports.index');
    Route::post('/jana-laporan/pdf', [\App\Http\Controllers\JanaLaporanController::class, 'download'])->middleware('throttle:5,1,abm-pdf:')->middleware(EnsureReportingAccess::class.':laporan')->name('reports.pdf');
    Route::get('/ekstrak-excel', [\App\Http\Controllers\EkstrakExcelController::class, 'index'])->middleware(EnsureReportingAccess::class.':laporan')->name('exports.index');
    Route::post('/ekstrak-excel', [\App\Http\Controllers\EkstrakExcelController::class, 'download'])->middleware('throttle:5,1')->middleware(EnsureReportingAccess::class.':laporan')->name('exports.download');
    Route::get('/uji-peranan', [\App\Http\Controllers\UjiPerananController::class, 'index'])->name('role-test.index');
    Route::post('/uji-peranan/profil', [\App\Http\Controllers\UjiPerananController::class, 'createProfiles'])->name('role-test.profiles');
    Route::post('/uji-peranan', [\App\Http\Controllers\UjiPerananController::class, 'start'])->name('role-test.start');
    Route::post('/uji-peranan/tamat', [\App\Http\Controllers\UjiPerananController::class, 'stop'])->name('role-test.stop');
    Route::get('/bida-peruntukan/{bid}/fotostat/pautan',[\App\Http\Controllers\FotostatController::class,'links'])->whereNumber('bid')->name('fotostat.links');
    Route::post('/bida-peruntukan/{bid}/fotostat/pautan',[\App\Http\Controllers\FotostatController::class,'attach'])->whereNumber('bid')->middleware('throttle:30,1')->name('fotostat.attach');
    Route::get('/bida-peruntukan/{bid}/fotostat/nyahaktifkan',[\App\Http\Controllers\FotostatController::class,'deactivateForm'])->whereNumber('bid')->name('fotostat.deactivate-form');
    Route::post('/bida-peruntukan/{bid}/fotostat/nyahaktifkan',[\App\Http\Controllers\FotostatController::class,'deactivate'])->whereNumber('bid')->middleware('throttle:30,1')->name('fotostat.deactivate');
    Route::get('/bida-peruntukan/{bid}/program', [\App\Http\Controllers\ProgramAktivitiController::class, 'index'])->whereNumber('bid')->name('programs.index');
    Route::get('/bida-peruntukan/{bid}/program/tambah', [\App\Http\Controllers\ProgramAktivitiController::class, 'form'])->whereNumber('bid')->name('programs.create');
    Route::post('/bida-peruntukan/{bid}/program', [\App\Http\Controllers\ProgramAktivitiController::class, 'save'])->whereNumber('bid')->middleware('throttle:30,1')->name('programs.store');
    Route::get('/bida-peruntukan/{bid}/program/{program}', [\App\Http\Controllers\ProgramAktivitiController::class, 'form'])->whereNumber(['bid','program'])->name('programs.edit');
    Route::put('/bida-peruntukan/{bid}/program/{program}', [\App\Http\Controllers\ProgramAktivitiController::class, 'save'])->whereNumber(['bid','program'])->middleware('throttle:30,1')->name('programs.update');
    Route::get('/bida-peruntukan/{bid}/program/{program}/padam', [\App\Http\Controllers\ProgramAktivitiController::class, 'deleteForm'])->whereNumber(['bid','program'])->name('programs.delete-form');
    Route::delete('/bida-peruntukan/{bid}/program/{program}', [\App\Http\Controllers\ProgramAktivitiController::class, 'destroy'])->whereNumber(['bid','program'])->middleware('throttle:30,1')->name('programs.destroy');
    Route::get('/bida-peruntukan/{bid}/anggaran/{estimate}/jadual', [\App\Http\Controllers\EditorAnggaranController::class, 'show'])->whereNumber(['bid','estimate'])->name('estimates.editor');
    Route::post('/bida-peruntukan/{bid}/anggaran/{estimate}/jadual/kategori', [\App\Http\Controllers\EditorAnggaranController::class, 'kategoriProgram'])->whereNumber(['bid','estimate'])->middleware('throttle:30,1')->name('estimates.program-category');
    Route::post('/bida-peruntukan/{bid}/anggaran/{estimate}/jadual', [\App\Http\Controllers\EditorAnggaranController::class, 'save'])->whereNumber(['bid','estimate'])->middleware('throttle:30,1')->name('estimates.editor-save');
    Route::get('/bida-peruntukan/{bid}/anggaran/{estimate}', [AnggaranController::class, 'show'])->whereNumber(['bid','estimate'])->name('estimates.show');
    Route::get('/bida-peruntukan/{bid}/mystep', [\App\Http\Controllers\MystepController::class, 'show'])->whereNumber('bid')->name('mystep.show');
    Route::get('/bida-peruntukan/{bid}/mystep/jadual', [\App\Http\Controllers\MystepController::class, 'editor'])->whereNumber('bid')->name('mystep.editor');
    Route::post('/bida-peruntukan/{bid}/mystep/jadual', [\App\Http\Controllers\MystepController::class, 'save'])->whereNumber('bid')->middleware('throttle:30,1')->name('mystep.save');
    Route::get('/bida-peruntukan/{bid}/pilih-os', [AnggaranController::class, 'navigate'])->whereNumber('bid')->name('estimates.navigate');
    Route::get('/bida-peruntukan/{bid}/gaji-emolumen/draf', [\App\Http\Controllers\DrafGajiEmolumenController::class, 'show'])
        ->whereNumber('bid')->middleware('throttle:60,1')->name('gaji.draft-show');
    Route::put('/bida-peruntukan/{bid}/gaji-emolumen/draf', [\App\Http\Controllers\DrafGajiEmolumenController::class, 'update'])
        ->whereNumber('bid')->middleware('throttle:60,1')->name('gaji.draft-update');
    Route::get('/bida-peruntukan/{bid}/gaji-emolumen', [BidaPeruntukanController::class, 'gajiPermanent'])
        ->whereNumber('bid')->name('gaji.permanent');
    Route::post('/bida-peruntukan/{bid}/gaji-emolumen', [BidaPeruntukanController::class, 'gajiPermanent'])
        ->whereNumber('bid')->middleware('throttle:30,1')->name('gaji.permanent-open');
    Route::get('/bida-peruntukan/{bid}/gaji-emolumen/pratonton', [BidaPeruntukanController::class, 'gajiPreview'])
        ->whereNumber('bid')->name('gaji.preview');
    Route::put('/bida-peruntukan/{bid}/gaji-emolumen/pratonton/draf', [BidaPeruntukanController::class, 'saveGajiPreview'])
        ->whereNumber('bid')->middleware('throttle:60,1')->name('gaji.preview-save');

    Route::get('/bida-peruntukan', [BidaPeruntukanController::class, 'index'])->name('bids.index');
    Route::get('/bida-peruntukan/kitaran/{cycle}/ptj/{ptj}/aktiviti/{activity}/aktifkan', [BidaPeruntukanController::class, 'bidForm'])->whereNumber(['cycle','ptj','activity'])->name('bids.activate-form');
    Route::post('/bida-peruntukan/kitaran/{cycle}/ptj/{ptj}/aktiviti/{activity}/aktifkan', [BidaPeruntukanController::class, 'activateBid'])->whereNumber(['cycle','ptj','activity'])->middleware('throttle:30,1')->name('bids.activate');
    Route::get('/bida-peruntukan/{bid}/nyahaktifkan', [BidaPeruntukanController::class, 'deactivateBidForm'])
        ->whereNumber('bid')->name('bids.deactivate-form');
    Route::post('/bida-peruntukan/{bid}/nyahaktifkan', [BidaPeruntukanController::class, 'deactivateBid'])
        ->whereNumber('bid')->middleware('throttle:30,1')->name('bids.deactivate');
    Route::post('/bida-peruntukan/{bid}/hantar', [BidaPeruntukanController::class, 'submit'])
        ->whereNumber('bid')->middleware('throttle:30,1,abm-bid-submit:')->name('bids.submit');
    Route::get('/bida-peruntukan/{bid}/os/{os}/nyahaktifkan', [BidaPeruntukanController::class, 'deactivateOsForm'])
        ->whereNumber(['bid', 'os'])->name('bids.os-deactivate-form');
    Route::post('/bida-peruntukan/{bid}/os/{os}/nyahaktifkan', [BidaPeruntukanController::class, 'deactivateOs'])
        ->whereNumber(['bid', 'os'])->middleware('throttle:30,1')->name('bids.os-deactivate');
    Route::get('/semakan-bidaan', [\App\Http\Controllers\SemakanBidaanController::class, 'index'])->name('reviews.index');
    Route::get('/semakan-bidaan/{bid}', [\App\Http\Controllers\SemakanBidaanController::class, 'show'])
        ->whereNumber('bid')->name('reviews.show');
    Route::post('/semakan-bidaan/muktamad-pukal', [\App\Http\Controllers\TindakanSemakanController::class, 'bulk'])
        ->middleware('throttle:15,1,abm-review-bulk')->name('reviews.bulk');
    Route::post('/semakan-bidaan/{bid}/keputusan', [\App\Http\Controllers\TindakanSemakanController::class, 'decision'])
        ->whereNumber('bid')->middleware('throttle:30,1,abm-review-decision')->name('reviews.decision');
    Route::get('/semakan-bidaan/{bid}/thread', [\App\Http\Controllers\TindakanSemakanController::class, 'threads'])
        ->whereNumber('bid')->name('reviews.threads');
    Route::post('/semakan-bidaan/{bid}/thread/{thread?}', [\App\Http\Controllers\TindakanSemakanController::class, 'write'])
        ->whereNumber(['bid', 'thread'])->middleware('throttle:30,1,abm-review-thread')->name('reviews.thread-write');
    Route::get('/bida-peruntukan/{bid}', [BidaPeruntukanController::class, 'show'])->whereNumber('bid')->name('bids.show');
    Route::get('/bida-peruntukan/{bid}/os/{os}/aktifkan', [BidaPeruntukanController::class, 'osForm'])->whereNumber(['bid','os'])->name('bids.os-form');
    Route::post('/bida-peruntukan/{bid}/os/{os}/aktifkan', [BidaPeruntukanController::class, 'activateOs'])->whereNumber(['bid','os'])->middleware('throttle:30,1')->name('bids.os-activate');
    Route::get('/pentadbiran/rujukan/perbelanjaan-terdahulu', [\App\Http\Controllers\PerbelanjaanSejarahController::class, 'index'])->name('historical.index');
    Route::post('/pentadbiran/rujukan/perbelanjaan-terdahulu', [\App\Http\Controllers\PerbelanjaanSejarahController::class, 'store'])->middleware('throttle:5,1')->name('historical.store');
    Route::get('/pentadbiran/rujukan/perbelanjaan-terdahulu/{import}', [\App\Http\Controllers\PerbelanjaanSejarahController::class, 'show'])->whereNumber('import')->name('historical.show');
    Route::post('/pentadbiran/rujukan/perbelanjaan-terdahulu/{import}/sahkan', [\App\Http\Controllers\PerbelanjaanSejarahController::class, 'verify'])->whereNumber('import')->middleware('throttle:5,1')->name('historical.verify');
    Route::get('/pentadbiran/kitaran', [KitaranController::class, 'index'])->name('cycles.index');
    Route::get('/pentadbiran/kitaran/tambah', [KitaranController::class, 'create'])->name('cycles.create');
    Route::post('/pentadbiran/kitaran', [KitaranController::class, 'store'])->middleware('throttle:30,1')->name('cycles.store');
    Route::get('/pentadbiran/kitaran/{cycle}/fasa/tambah', [KitaranController::class, 'phaseForm'])->whereNumber('cycle')->name('phases.create');
    Route::post('/pentadbiran/kitaran/{cycle}/fasa', [KitaranController::class, 'phaseSave'])->whereNumber('cycle')->middleware('throttle:30,1')->name('phases.store');
    Route::get('/pentadbiran/kitaran/{cycle}/fasa/{phase}/pinda', [KitaranController::class, 'phaseForm'])->whereNumber(['cycle','phase'])->name('phases.edit');
    Route::put('/pentadbiran/kitaran/{cycle}/fasa/{phase}', [KitaranController::class, 'phaseSave'])->whereNumber(['cycle','phase'])->middleware('throttle:30,1')->name('phases.update');
    Route::get('/pentadbiran/kitaran/{cycle}/fasa/{phase}/tindakan/{action}', [KitaranController::class, 'actionForm'])->whereNumber(['cycle','phase'])->name('phases.action');
    Route::post('/pentadbiran/kitaran/{cycle}/fasa/{phase}/tindakan/{action}', [KitaranController::class, 'actionSave'])->whereNumber(['cycle','phase'])->middleware('throttle:30,1')->name('phases.execute');
    Route::get('/pentadbiran/aktiviti-kewangan', [AksesPeruntukanController::class, 'index'])->name('permissions.index');
    Route::get('/pentadbiran/aktiviti-kewangan/{kind}/{key}', [AksesPeruntukanController::class, 'edit'])
        ->whereIn('kind', ['kategori', 'ptj'])->where('key', '[A-Za-z0-9-]+')->name('permissions.edit');
    Route::post('/pentadbiran/aktiviti-kewangan/{kind}/{key}/aktiviti/{activity}', [AksesPeruntukanController::class, 'save'])
        ->whereIn('kind', ['kategori', 'ptj'])->whereNumber('activity')->where('key', '[A-Za-z0-9-]+')
        ->middleware('throttle:30,1')->name('permissions.save');
    Route::get('/bida-peruntukan/{bid}/anggaran/{estimate}/cadangan-item', [\App\Http\Controllers\EditorAnggaranController::class, 'cadangan'])
        ->whereNumber(['bid', 'estimate'])->name('estimates.item-proposals');
    Route::get('/bida-peruntukan/{bid}/anggaran/{estimate}/cadangan-item/saya', [\App\Http\Controllers\EditorAnggaranController::class, 'cadangan'])
        ->whereNumber(['bid', 'estimate'])->name('estimates.item-proposals.mine');
    Route::delete('/bida-peruntukan/{bid}/anggaran/{estimate}/cadangan-item/saya/{proposal}', [\App\Http\Controllers\EditorAnggaranController::class, 'padamCadangan'])
        ->whereNumber(['bid', 'estimate', 'proposal'])->middleware('throttle:30,1')->name('estimates.item-proposals.withdraw');
    Route::post('/bida-peruntukan/{bid}/anggaran/{estimate}/cadangan-item', [\App\Http\Controllers\EditorAnggaranController::class, 'simpanCadangan'])
        ->whereNumber(['bid', 'estimate'])->middleware('throttle:30,1')->name('estimates.item-proposals.store');
    Route::get('/pentadbiran/cadangan-item', [\App\Http\Controllers\SemakanCadanganItemController::class, 'index'])
        ->name('item-proposals.index');
    Route::get('/pentadbiran/cadangan-item/{proposal}', [\App\Http\Controllers\SemakanCadanganItemController::class, 'show'])
        ->whereNumber('proposal')->name('item-proposals.show');
    Route::post('/pentadbiran/cadangan-item/{proposal}', [\App\Http\Controllers\SemakanCadanganItemController::class, 'decide'])
        ->whereNumber('proposal')->middleware('throttle:30,1')->name('item-proposals.decide');

    Route::get('/permohonan-pendaftaran', [\App\Http\Controllers\PermohonanPendaftaranController::class,'index'])->name('registration.index');
    Route::get('/permohonan-pendaftaran/mohon', [\App\Http\Controllers\PermohonanPendaftaranController::class,'form'])->name('registration.create');
    Route::post('/permohonan-pendaftaran', [\App\Http\Controllers\PermohonanPendaftaranController::class,'store'])->middleware('throttle:30,1')->name('registration.store');
    Route::get('/permohonan-pendaftaran/{registration}', [\App\Http\Controllers\PermohonanPendaftaranController::class,'show'])->whereNumber('registration')->name('registration.show');
    Route::post('/permohonan-pendaftaran/{registration}/tarik-balik', [\App\Http\Controllers\PermohonanPendaftaranController::class,'withdraw'])->whereNumber('registration')->middleware('throttle:30,1')->name('registration.withdraw');
    Route::get('/pentadbiran/pengguna/permohonan', [\App\Http\Controllers\PermohonanPendaftaranController::class,'adminIndex'])->name('users.registrations.index');
    Route::get('/pentadbiran/pengguna/permohonan/{registration}', [\App\Http\Controllers\PermohonanPendaftaranController::class,'adminShow'])->whereNumber('registration')->name('users.registrations.show');
    Route::post('/pentadbiran/pengguna/permohonan/{registration}', [\App\Http\Controllers\PermohonanPendaftaranController::class,'adminDecide'])->whereNumber('registration')->middleware('throttle:30,1')->name('users.registrations.decide');
    Route::get('/pentadbiran/pengguna', [PenggunaController::class, 'index'])->name('users.index');
    Route::get('/pentadbiran/peristiwa-keselamatan', [\App\Http\Controllers\PeristiwaKeselamatanController::class, 'index'])->name('security-events.index');
    Route::get('/pentadbiran/pengguna/tambah', [PenggunaController::class, 'form'])->name('users.create');
    Route::post('/pentadbiran/pengguna', [PenggunaController::class, 'save'])->middleware('throttle:30,1')->name('users.store');
    Route::get('/pentadbiran/pengguna/{user}/pinda', [PenggunaController::class, 'form'])->whereNumber('user')->name('users.edit');
    Route::put('/pentadbiran/pengguna/{user}', [PenggunaController::class, 'save'])->whereNumber('user')->middleware('throttle:30,1')->name('users.update');
    Route::post('/pentadbiran/pengguna/{user}/tamatkan-sesi', [PenggunaController::class, 'revoke'])->whereNumber('user')->middleware('throttle:10,1')->name('users.revoke');
    Route::post('/sesi/keluar-semua', [PenggunaController::class, 'logoutAll'])->middleware('throttle:10,1')->name('session.logout-all');
    Route::get('/utama', \App\Http\Controllers\UtamaController::class)->name('home');
    Route::get('/pentadbiran/rujukan/{section}', [ReferenceController::class, 'index'])
        ->whereIn('section', ['ptj', 'aktiviti', 'tempat-bertugas', 'os'])->name('references');
    Route::get('/pentadbiran/rujukan/{section}/tambah', [\App\Http\Controllers\PindaRujukanOrganisasiController::class, 'create'])
        ->whereIn('section', ['ptj', 'aktiviti', 'tempat-bertugas'])->name('organisational-references.create');
    Route::post('/pentadbiran/rujukan/{section}', [\App\Http\Controllers\PindaRujukanOrganisasiController::class, 'store'])
        ->whereIn('section', ['ptj', 'aktiviti', 'tempat-bertugas'])->middleware('throttle:30,1,org-reference-create:')
        ->name('organisational-references.store');
    Route::get('/pentadbiran/rujukan/{section}/{record}/pinda', [\App\Http\Controllers\PindaRujukanOrganisasiController::class, 'edit'])
        ->whereIn('section', ['ptj', 'aktiviti', 'tempat-bertugas'])->whereNumber('record')->name('organisational-references.edit');
    Route::put('/pentadbiran/rujukan/{section}/{record}', [\App\Http\Controllers\PindaRujukanOrganisasiController::class, 'update'])
        ->whereIn('section', ['ptj', 'aktiviti', 'tempat-bertugas'])->whereNumber('record')->middleware('throttle:30,1,org-reference-update:')->name('organisational-references.update');
    Route::get('/pentadbiran/rujukan/{section}/{record}/tindakan/{action}', [\App\Http\Controllers\PindaRujukanOrganisasiController::class, 'lifecycleConfirm'])
        ->whereIn('section', ['ptj', 'aktiviti', 'tempat-bertugas'])->whereNumber('record')
        ->whereIn('action', ['padam', 'nyahaktifkan', 'aktifkan-semula'])->name('organisational-references.lifecycle-confirm');
    Route::post('/pentadbiran/rujukan/{section}/{record}/tindakan/{action}', [\App\Http\Controllers\PindaRujukanOrganisasiController::class, 'lifecycleApply'])
        ->whereIn('section', ['ptj', 'aktiviti', 'tempat-bertugas'])->whereNumber('record')
        ->whereIn('action', ['padam', 'nyahaktifkan', 'aktifkan-semula'])->middleware('throttle:30,1,org-reference-lifecycle:')
        ->name('organisational-references.lifecycle-apply');
    Route::get('/pentadbiran/rujukan/os/tambah', [RujukanOsController::class, 'form'])->name('os-catalogue.create');
    Route::post('/pentadbiran/rujukan/os', [RujukanOsController::class, 'save'])
        ->middleware('throttle:30,1,os-catalogue-write:')->name('os-catalogue.store');
    Route::get('/pentadbiran/rujukan/os/{os}/pinda', [RujukanOsController::class, 'form'])
        ->whereNumber('os')->name('os-catalogue.edit');
    Route::put('/pentadbiran/rujukan/os/{os}', [RujukanOsController::class, 'save'])
        ->whereNumber('os')->middleware('throttle:30,1,os-catalogue-write:')->name('os-catalogue.update');
    Route::get('/pentadbiran/rujukan/os/{os}/padam', [RujukanOsController::class, 'confirmDelete'])
        ->whereNumber('os')->name('os-catalogue.delete-form');
    Route::delete('/pentadbiran/rujukan/os/{os}', [RujukanOsController::class, 'delete'])
        ->whereNumber('os')->middleware('throttle:30,1,os-catalogue-write:')->name('os-catalogue.destroy');
    Route::get('/pentadbiran/rujukan/os/{os}/sumber', [\App\Http\Controllers\SumberRujukanOsController::class, 'show'])
        ->whereNumber('os')->name('os-catalogue.source');
    Route::prefix('/pentadbiran/rujukan/os/{os}/pilihan')->where(['os'=>'[0-9]+'])->group(function () {
        Route::get('/', [\App\Http\Controllers\RujukanPilihanOsController::class, 'index'])->name('os-options.index');
        Route::get('/{group}/tambah', [\App\Http\Controllers\RujukanPilihanOsController::class, 'create'])->name('os-options.create');
        Route::post('/{group}', [\App\Http\Controllers\RujukanPilihanOsController::class, 'store'])->middleware('throttle:30,1')->name('os-options.store');
        Route::get('/{group}/{key}/pinda', [\App\Http\Controllers\RujukanPilihanOsController::class, 'edit'])->name('os-options.edit');
        Route::put('/{group}/{key}', [\App\Http\Controllers\RujukanPilihanOsController::class, 'update'])->middleware('throttle:30,1')->name('os-options.update');
        Route::get('/{group}/{key}/tindakan/{action}', [\App\Http\Controllers\RujukanPilihanOsController::class, 'confirm'])->whereIn('action',['nyahaktifkan','aktifkan-semula','padam'])->name('os-options.confirm');
        Route::post('/{group}/{key}/tindakan/{action}', [\App\Http\Controllers\RujukanPilihanOsController::class, 'apply'])->whereIn('action',['nyahaktifkan','aktifkan-semula','padam'])->middleware('throttle:30,1')->name('os-options.apply');
    });
    Route::prefix('/pentadbiran/rujukan/struktur')->group(function () {
        Route::get('/pemetaan', [\App\Http\Controllers\RujukanStrukturController::class, 'index'])->name('structure.index');
        Route::get('/{kind}/{id}/pinda', [\App\Http\Controllers\RujukanStrukturController::class, 'form'])->whereNumber('id')->whereIn('kind',['ptj','pemetaan','tempat-bertugas'])->name('structure.form');
        Route::post('/{kind}/{id}/semak', [\App\Http\Controllers\RujukanStrukturController::class, 'preview'])->whereNumber('id')->whereIn('kind',['ptj','pemetaan','tempat-bertugas'])->middleware('throttle:30,1')->name('structure.preview');
        Route::post('/{kind}/{id}/terbit', [\App\Http\Controllers\RujukanStrukturController::class, 'publish'])->whereNumber('id')->whereIn('kind',['ptj','pemetaan','tempat-bertugas'])->middleware('throttle:10,1')->name('structure.publish');
    });
    Route::prefix('/pentadbiran/rujukan/rpm-objektif')->group(function () {
        Route::get('/', [\App\Http\Controllers\RujukanRpmController::class, 'index'])->name('rpm.index');
        Route::get('/{level}/tambah', [\App\Http\Controllers\RujukanRpmController::class, 'create'])->name('rpm.create');
        Route::post('/{level}', [\App\Http\Controllers\RujukanRpmController::class, 'store'])->middleware('throttle:30,1')->name('rpm.store');
        Route::get('/{level}/{id}/pinda', [\App\Http\Controllers\RujukanRpmController::class, 'edit'])->whereNumber('id')->name('rpm.edit');
        Route::put('/{level}/{id}', [\App\Http\Controllers\RujukanRpmController::class, 'update'])->whereNumber('id')->middleware('throttle:30,1')->name('rpm.update');
        Route::get('/{level}/{id}/tindakan/{action}', [\App\Http\Controllers\RujukanRpmController::class, 'confirm'])->whereNumber('id')->whereIn('action',['nyahaktifkan','aktifkan-semula','padam'])->name('rpm.confirm');
        Route::post('/{level}/{id}/tindakan/{action}', [\App\Http\Controllers\RujukanRpmController::class, 'apply'])->whereNumber('id')->whereIn('action',['nyahaktifkan','aktifkan-semula','padam'])->middleware('throttle:30,1')->name('rpm.apply');
    });
    Route::get('/pentadbiran/rujukan/personel', [\App\Http\Controllers\RujukanPersonelController::class, 'index'])->name('personnel.index');
    Route::get('/pentadbiran/rujukan/personel/tambah', [\App\Http\Controllers\RujukanPersonelController::class, 'create'])->name('personnel.create');
    Route::post('/pentadbiran/rujukan/personel', [\App\Http\Controllers\RujukanPersonelController::class, 'store'])->middleware('throttle:30,1')->name('personnel.store');
    Route::get('/pentadbiran/rujukan/personel/{record}/pinda', [\App\Http\Controllers\RujukanPersonelController::class, 'edit'])->whereNumber('record')->name('personnel.edit');
    Route::put('/pentadbiran/rujukan/personel/{record}', [\App\Http\Controllers\RujukanPersonelController::class, 'update'])->whereNumber('record')->middleware('throttle:30,1')->name('personnel.update');
    Route::get('/pentadbiran/rujukan/personel/{record}/tindakan/{action}', [\App\Http\Controllers\RujukanPersonelController::class, 'confirm'])->whereNumber('record')->whereIn('action', ['nyahaktifkan','aktifkan-semula'])->name('personnel.confirm');
    Route::post('/pentadbiran/rujukan/personel/{record}/tindakan/{action}', [\App\Http\Controllers\RujukanPersonelController::class, 'apply'])->whereNumber('record')->whereIn('action', ['nyahaktifkan','aktifkan-semula'])->middleware('throttle:30,1')->name('personnel.apply');
    Route::get('/pentadbiran/rujukan/os/kadar', [KadarOsController::class, 'index'])->name('os-rates.index');
    Route::get('/pentadbiran/rujukan/os/kadar/{kitaran}/pinda', [KadarOsController::class, 'edit'])
        ->whereNumber('kitaran')->name('os-rates.edit');
    Route::post('/pentadbiran/rujukan/os/kadar/{kitaran}/semak', [KadarOsController::class, 'preview'])
        ->whereNumber('kitaran')->middleware('throttle:30,1,os-rate-preview:')->name('os-rates.preview');
    Route::post('/pentadbiran/rujukan/os/kadar/{kitaran}/terbit', [KadarOsController::class, 'publish'])
        ->whereNumber('kitaran')->middleware('throttle:10,1,os-rate-publish:')->name('os-rates.publish');
    Route::get('/sesi/status', function (\Illuminate\Http\Request $request) {
        return response()->json(['deadline' => min($request->session()->get('abm_last_activity') + 1800,
            $request->session()->get('abm_authenticated_at') + 28800)]);
    })->middleware('throttle:30,1,abm-session-status:')->name('session.status');
    Route::post('/sesi/teruskan', function (\Illuminate\Http\Request $request) {
        return $request->expectsJson()
            ? response()->json(['deadline' => min($request->session()->get('abm_last_activity') + 1800,
                $request->session()->get('abm_authenticated_at') + 28800)])
            : redirect()->route('home');
    })->middleware('throttle:30,1,abm-session-continue:')->name('session.continue');
});
