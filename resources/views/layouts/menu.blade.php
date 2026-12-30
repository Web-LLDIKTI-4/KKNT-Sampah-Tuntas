<!-- Navbar: Start -->
<nav class="layout-navbar container shadow-none py-0">
    <div class="navbar navbar-expand-lg landing-navbar border-top-0 px-4 px-md-8">
    <!-- Menu logo wrapper: Start -->
    <div class="navbar-brand app-brand demo d-flex py-0 py-lg-2 me-6">
        <!-- Mobile menu toggle: Start-->
        <button
        class="navbar-toggler border-0 px-0 me-2"
        type="button"
        data-bs-toggle="collapse"
        data-bs-target="#navbarSupportedContent"
        aria-controls="navbarSupportedContent"
        aria-expanded="false"
        aria-label="Toggle navigation">
        <i class="tf-icons ri-menu-fill ri-24px align-middle"></i>
        </button>
        <!-- Mobile menu toggle: End-->
        <a href="{{ url('/home') }}" class="app-brand-link">
        <span class="app-brand-logo">
            <span style="color: #666cff">
            <img src="../../assets/images/LLDIKTI-LOGOrev1-1-768x142.png" height="28">
            </span>
        </span>
        </a>
    </div>
    <!-- Menu logo wrapper: End -->
    <!-- Menu wrapper: Start -->
    <div class="collapse navbar-collapse landing-nav-menu" id="navbarSupportedContent">
        <button
        class="navbar-toggler border-0 text-heading position-absolute end-0 top-0 scaleX-n1-rtl"
        type="button"
        data-bs-toggle="collapse"
        data-bs-target="#navbarSupportedContent"
        aria-controls="navbarSupportedContent"
        aria-expanded="false"
        aria-label="Toggle navigation">
        <i class="tf-icons ri-close-fill"></i>
        </button>
        <ul class="navbar-nav me-auto p-4 p-lg-0">
        <li class="nav-item">
            <a class="nav-link fw-medium" aria-current="page" href="{{ url('/home') }}">Beranda</a>
        </li>
            @unless (Auth::user()->isLockedByPelaksanaan())
            @if(in_array(Auth::user()->role, ['admin']))
                <li class="nav-item mega-dropdown">
                    <a
                    href="javascript:void(0);"
                    class="nav-link dropdown-toggle navbar-ex-14-mega-dropdown mega-dropdown fw-medium"
                    aria-expanded="false"
                    data-bs-toggle="mega-dropdown"
                    data-trigger="hover">
                        <span data-i18n="Pages">Data</span>
                    </a>
                    <div class="dropdown-menu p-4 p-lg-6">
                        <div class="row gy-4">
                            <div class="col-12 col-lg">
                                <div class="h6 d-flex align-items-center mb-2 mb-lg-4">
                                    <div class="avatar avatar-sm flex-shrink-0 me-2">
                                    <span class="avatar-initial rounded bg-label-primary"><i class="ri-layout-grid-line"></i></span>
                                    </div>
                                    <span class="ps-1">Kelola Data</span>
                                </div>
                                <ul class="nav flex-column">
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('perguruantinggi') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i>
                                            <span data-i18n="Pricing">Perguruan Tinggi</span>
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('dpl') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i>
                                            <span data-i18n="Pricing">Data DPL</span>
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('mahasiswa') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i>
                                            <span data-i18n="Pricing">Data Mahasiswa</span>
                                        </a>
                                    </li>
                                    @can('manage', App\Models\Dplmentoring::class)
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ route('admmentoring.index') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i>
                                            <span data-i18n="Pricing">Bimbingan Mahasiswa</span>
                                        </a>
                                    </li>
                                    @endcan
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('user') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i>
                                            <span data-i18n="Pricing">Kelola Pengguna</span>
                                        </a>
                                    </li>

                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('admevaluasikegiatan') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i>
                                            <span data-i18n="Pricing">Data Evaluasi</span>
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('kategori-kegiatan') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i>
                                            <span data-i18n="Pricing">Kategori Kegiatan</span>
                                        </a>
                                    </li>

                                </ul>
                            </div>
                            <div class="col-12 col-lg">
                                <div class="h6 d-flex align-items-center mb-2 mb-lg-4">
                                    <div class="avatar avatar-sm flex-shrink-0 me-2">
                                    <span class="avatar-initial rounded bg-label-primary"><i class="ri-lock-unlock-line"></i></span>
                                    </div>
                                    <span class="ps-1">Kelola Kegiatan</span>
                                </div>
                                <ul class="nav flex-column">
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('kecamatan') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Data Kecamatan
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('desa') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Data Kelurahan/Desa
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('desaprofile') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Profil Kelurahan/Desa
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('picdlh') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Kontak Pelaksana Program
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('lokasiprogram') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i>
                                            <span data-i18n="Pricing">Lokasi Program</span>
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('pjdesa') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Ketua Kelompok
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('panduan') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Dokumen
                                        </a>
                                    </li>
                                    @can('viewAny', App\Models\Faq::class)
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('faq') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> FAQ
                                        </a>
                                    </li>
                                    @endcan
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('rencanakerja') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Rencana Kerja
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('realisasikerja') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Realisasi Kerja
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('pelaksanaankkn') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Waktu Pelaksanan KKN PTS
                                        </a>
                                    </li>
                                </ul>
                            </div>
                            <div class="col-12 col-lg">
                                <div class="h6 d-flex align-items-center mb-2 mb-lg-4">
                                    <div class="avatar avatar-sm flex-shrink-0 me-2">
                                    <span class="avatar-initial rounded bg-label-primary"><i class="ri-image-fill"></i></span>
                                    </div>
                                    <span class="ps-1">Kelola Laporan</span>
                                </div>
                                <ul class="nav flex-column">
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('admlogkegiatan') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Log Harian Mahasiswa
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ route('pendataanpemilahan.index') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Pendataan Sampah Penduduk
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('admlogbulanan') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Log Bulanan Mahasiswa
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('admlogkehadiran') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Kehadiran Mahasiswa
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('lapcapaiankegiatan') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Evaluasi Pendataan Sampah
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ route('rekapsampah') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Rekap Data Sampah
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ route('capaian-kpi') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Capaian KPI Kelurahan/Desa
                                        </a>
                                    </li>
                                    {{-- <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ route('dashboard-pengurangan-sampah') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Dashboard Pengurangan Sampah
                                        </a>
                                    </li> --}}
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('laptugasakhir') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Laporan Akhir
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('admlaporandpl') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Log Bulanan DPL
                                        </a>
                                    </li>
                                </ul>
                            </div>
                          {{--  <div class="col-lg-4 d-none d-lg-block">
                                <div class="h6 d-flex align-items-center mb-2 mb-lg-4">
                                    <div class="avatar avatar-sm flex-shrink-0 me-2">
                                    <span class="avatar-initial rounded bg-label-primary"><i class="ri-lock-unlock-line"></i></span>
                                    </div>
                                    <span class="ps-1">Konversi Nilai</span>
                                </div>
                                <ul class="nav flex-column">
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('admstructureform') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Structure Form
                                        </a>
                                    </li>
                                     <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('admfreeform') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Free Form
                                        </a>
                                    </li>

                                </ul>
                            </div> --}}
                        </div>
                    </div>
                </li>

            @elseif(in_array(Auth::user()->role, ['dpl']))
                <li class="nav-item mega-dropdown">
                    <a
                        href="javascript:void(0);"
                        class="nav-link dropdown-toggle navbar-ex-14-mega-dropdown mega-dropdown fw-medium"
                        aria-expanded="false"
                        data-bs-toggle="mega-dropdown"
                        data-trigger="hover">
                        <span data-i18n="Pages">Kelola Data</span>
                    </a>
                    <div class="dropdown-menu p-4 p-lg-6">
                    <div class="row gy-4">
                        <div class="col-12 col-lg">
                            <div class="h6 d-flex align-items-center mb-2 mb-lg-4">
                                <div class="avatar avatar-sm flex-shrink-0 me-2">
                                <span class="avatar-initial rounded bg-label-primary"><i class="ri-lock-unlock-line"></i></span>
                                </div>
                                <span class="ps-1">Laporan & Mentoring</span>
                            </div>
                            <ul class="nav flex-column">
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('dpllaporan') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Laporan Bulanan
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('dplmentoring') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Kelola Mahasiswa
                                    </a>
                                </li>
                               {{--  <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('dplkonversinilai') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Konversi Nilai
                                    </a>
                                </li>
                               <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('dplfreeform') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Konversi Nilai Free Form
                                    </a>
                                </li> --}}
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('dpllaptugasakhir') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Laporan Akhir
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('rencanakerja') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Rencana Kerja
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('realisasikerja') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Realisasi Kerja
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('desaprofile') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Profil Kelurahan/Desa
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('picdlh') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Kontak Pelaksana Program
                                    </a>
                                </li>
                            </ul>
                        </div>
                        <div class="col-12 col-lg">
                        <div class="h6 d-flex align-items-center mb-2 mb-lg-4">
                            <div class="avatar avatar-sm flex-shrink-0 me-2">
                            <span class="avatar-initial rounded bg-label-primary"><i class="ri-image-fill"></i></span>
                            </div>
                            <span class="ps-1">Rekap Kegiatan Mahasiswa</span>
                        </div>
                        <ul class="nav flex-column">
                            <li class="nav-item">
                                <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('admlogkegiatan') }}">
                                    <i class="menu-icon tf-icons ri-circle-line me-2"></i> Log Harian
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ route('pendataanpemilahan.index') }}">
                                    <i class="menu-icon tf-icons ri-circle-line me-2"></i> Pendataan Sampah Penduduk
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('admlogbulanan') }}">
                                    <i class="menu-icon tf-icons ri-circle-line me-2"></i> Log Bulanan
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('admlogkehadiran') }}">
                                    <i class="menu-icon tf-icons ri-circle-line me-2"></i> Kehadiran Mahasiswa
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('lapcapaiankegiatan') }}">
                                    <i class="menu-icon tf-icons ri-circle-line me-2"></i> Evaluasi Pendataan Sampah
                                </a>
                            </li>
                        </ul>
                        </div>
                    </div>
                    </div>
                </li>
            @elseif (Auth::user()->role === 'pt' || Auth::user()->isPemantau())
                <li class="nav-item mega-dropdown">
                    <a
                        href="javascript:void(0);"
                        class="nav-link dropdown-toggle navbar-ex-14-mega-dropdown mega-dropdown fw-medium"
                        aria-expanded="false"
                        data-bs-toggle="mega-dropdown"
                        data-trigger="hover">
                        <span data-i18n="Pages">Kelola Data</span>
                    </a>
                    <div class="dropdown-menu p-4 p-lg-6">
                    <div class="row gy-4">
                        <div class="col-12 col-lg">
                            <div class="h6 d-flex align-items-center mb-2 mb-lg-4">
                                <div class="avatar avatar-sm flex-shrink-0 me-2">
                                <span class="avatar-initial rounded bg-label-primary"><i class="ri-lock-unlock-line"></i></span>
                                </div>
                                <span class="ps-1">Laporan & Evaluasi Kegiatan</span>
                            </div>
                            <ul class="nav flex-column">
                                {{-- <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('dpllaporan') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Laporan Bulanan
                                    </a>
                                </li> --}}
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('ptdpl') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Data DPL
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('ptmahasiswa') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Data Mahasiswa
                                    </a>
                                </li>
                                @can('viewAny', App\Models\Dplmentoring::class)
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ route('admmentoring.index') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Bimbingan Mahasiswa
                                        </a>
                                    </li>
                                @endcan
                                @if (Auth::user()->role === 'pt')
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('ptpjdesa') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Ketua Kelompok
                                        </a>
                                    </li>
                                @endif
                                @if (Auth::user()->isPemantau())
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('picpj') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Data PIC/PJ
                                        </a>
                                    </li>
                                @endif
                                {{-- @if (Auth::user()->role === 'pt')
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('dplkonversinilai') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Konversi Nilai
                                        </a>
                                    </li>
                                @endif --}}
                                @if (Auth::user()->role === 'pt')
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('admlaporandpl') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Log Bulanan DPL
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('pttugasakhir') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Laporan Akhir
                                        </a>
                                    </li>
                                @endif
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url(Auth::user()->isPemantau() ? 'admevaluasikegiatan' : 'ptevaluasikegiatan') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i>
                                        <span data-i18n="Pricing">Evaluasi Kegiatan</span>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('rencanakerja') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Rencana Kerja
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('realisasikerja') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Realisasi Kerja
                                    </a>
                                </li>
                                @if (Auth::user()->isPemantau())
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('pelaksanaankkn') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Waktu Pelaksanan KKN PTS
                                        </a>
                                    </li>
                                @endif
                                @unless (Auth::user()->role === 'pemda')
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('desaprofile') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Profil Kelurahan/Desa
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('picdlh') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Kontak Pelaksana Program
                                        </a>
                                    </li>
                                @endunless
                            </ul>
                        </div>
                        {{-- Pemda: kelola master wilayah --}}
                        @if (Auth::user()->role === 'pemda')
                            <div class="col-12 col-lg">
                                <div class="h6 d-flex align-items-center mb-2 mb-lg-4">
                                    <div class="avatar avatar-sm flex-shrink-0 me-2">
                                    <span class="avatar-initial rounded bg-label-primary"><i class="ri-lock-unlock-line"></i></span>
                                    </div>
                                    <span class="ps-1">Kelola Kegiatan</span>
                                </div>
                                <ul class="nav flex-column">
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('kecamatan') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Data Kecamatan
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('desa') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Data Kelurahan/Desa
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('desaprofile') }}">
                                            <i class="menu-icon tf-icons ri-circle-line me-2"></i> Profil Kelurahan/Desa
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        @endif
                        <div class="col-12 col-lg">
                        <div class="h6 d-flex align-items-center mb-2 mb-lg-4">
                            <div class="avatar avatar-sm flex-shrink-0 me-2">
                            <span class="avatar-initial rounded bg-label-primary"><i class="ri-image-fill"></i></span>
                            </div>
                            <span class="ps-1">Rekap Kegiatan Mahasiswa</span>
                        </div>
                        <ul class="nav flex-column">
                            <li class="nav-item">
                                <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('admlogkegiatan') }}">
                                    <i class="menu-icon tf-icons ri-circle-line me-2"></i> Log Harian Mahasiswa
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ route('pendataanpemilahan.index') }}">
                                    <i class="menu-icon tf-icons ri-circle-line me-2"></i> Pendataan Sampah Penduduk
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('admlogbulanan') }}">
                                    <i class="menu-icon tf-icons ri-circle-line me-2"></i> Log Bulanan Mahasiswa
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('admlogkehadiran') }}">
                                    <i class="menu-icon tf-icons ri-circle-line me-2"></i> Kehadiran Mahasiswa
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('lapcapaiankegiatan') }}">
                                    <i class="menu-icon tf-icons ri-circle-line me-2"></i> Evaluasi Pendataan Sampah
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ route('rekapsampah') }}">
                                    <i class="menu-icon tf-icons ri-circle-line me-2"></i> Rekap Data Sampah
                                </a>
                            </li>
                            @if (Auth::user()->isPemantau())
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ route('capaian-kpi') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Capaian KPI Kelurahan/Desa
                                    </a>
                                </li>
                            @endif
                            {{-- <li class="nav-item">
                                <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ route('dashboard-pengurangan-sampah') }}">
                                    <i class="menu-icon tf-icons ri-circle-line me-2"></i> Dashboard Pengurangan Sampah
                                </a>
                            </li> --}}
                        </ul>
                        </div>
                    </div>
                    </div>
                </li>
            @else
                <li class="nav-item mega-dropdown">
                    <a
                        href="javascript:void(0);"
                        class="nav-link dropdown-toggle navbar-ex-14-mega-dropdown mega-dropdown fw-medium"
                        aria-expanded="false"
                        data-bs-toggle="mega-dropdown"
                        data-trigger="hover">
                        <span data-i18n="Pages">Kelola Data</span>
                    </a>
                    <div class="dropdown-menu p-4 p-lg-6">
                    <div class="row gy-4">
                        <div class="col-12 col-lg">
                            <div class="h6 d-flex align-items-center mb-2 mb-lg-4">
                                <div class="avatar avatar-sm flex-shrink-0 me-2">
                                <span class="avatar-initial rounded bg-label-primary"><i class="ri-calendar-check-line"></i></span>
                                </div>
                                <span class="ps-1">Kegiatan Harian</span>
                            </div>
                            <ul class="nav flex-column">
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('logkehadiran') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Kehadiran Mahasiswa
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('logkegiatan') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Log Harian
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('pendataanpemilahan') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Pendataan Sampah Penduduk
                                    </a>
                                </li>
                            </ul>
                        </div>
                        <div class="col-12 col-lg">
                            <div class="h6 d-flex align-items-center mb-2 mb-lg-4">
                                <div class="avatar avatar-sm flex-shrink-0 me-2">
                                <span class="avatar-initial rounded bg-label-primary"><i class="ri-image-fill"></i></span>
                                </div>
                                <span class="ps-1">Laporan</span>
                            </div>
                            <ul class="nav flex-column">
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('logbulanan') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Log Bulanan
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('capaiankegiatan') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Evaluasi Pendataan Sampah
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('tugasakhir') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Laporan Akhir
                                    </a>
                                </li>
                            </ul>
                        </div>
                        <div class="col-12 col-lg">
                            <div class="h6 d-flex align-items-center mb-2 mb-lg-4">
                                <div class="avatar avatar-sm flex-shrink-0 me-2">
                                <span class="avatar-initial rounded bg-label-primary"><i class="ri-lock-unlock-line"></i></span>
                                </div>
                                <span class="ps-1">Perencanaan</span>
                            </div>
                            <ul class="nav flex-column">
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('rencanakerja') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Rencana Kerja
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('realisasikerja') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Realisasi Kerja
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link mega-dropdown-link d-flex align-items-center" href="{{ url('desaprofile') }}">
                                        <i class="menu-icon tf-icons ri-circle-line me-2"></i> Profil Kelurahan/Desa
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>
                    </div>
                </li>
            @endif
            @endunless
        </ul>
    </div>
    <div class="landing-menu-overlay d-lg-none"></div>
    <!-- Menu wrapper: End -->
    <!-- Toolbar: Start -->
    <ul class="navbar-nav flex-row align-items-center ms-auto">
        <!-- navbar button: Start -->
        <li class="nav-item navbar-dropdown dropdown-user dropdown">
            <a class="dropdown-toggle hide-arrow" href="javascript:void(0);" data-bs-toggle="dropdown" aria-expanded="true">
                <div class="avatar avatar-online">
                    <img src="{{ auth()->user()->role === 'mahasiswa' ? route('mhsprofile.getPoto') : route('profile.getPoto') }}?rand={{ time() }}" alt="" class="rounded-circle">
                </div>
            </a>
            <ul class="dropdown-menu dropdown-menu-end mt-3" data-bs-popper="static">
                <li>
                    <a class="dropdown-item waves-effect" href="{{ url('profile') }}">
                    <div class="d-flex">
                        <div class="flex-shrink-0 me-2">
                        <div class="avatar avatar-online">
                            <img src="{{ auth()->user()->role === 'mahasiswa' ? route('mhsprofile.getPoto') : route('profile.getPoto') }}?rand={{ time() }}" alt="" class="rounded-circle">
                        </div>
                        </div>
                        <div class="flex-grow-1">
                        <span class="fw-medium d-block small">{{ Auth::user()->name }}</span>
                        <small class="text-muted">{{ Str::upper(Auth::user()->role) }}</small>
                        </div>
                    </div>
                    </a>
                </li>
                <li>
                    <div class="dropdown-divider"></div>
                </li>
                <li>
                    <a class="dropdown-item waves-effect" href="{{ url(Auth::user()->role === 'mahasiswa' ? 'mhsprofile' : 'profile') }}">
                    <i class="ri-user-3-line ri-22px me-3"></i><span class="align-middle">Profil Saya</span>
                    </a>
                </li>
                <li>
                    <div class="dropdown-divider"></div>
                </li>
                <li>
                    <div class="d-grid px-4 pt-2 pb-1">
                    <form method="POST" action="{{ route('logout') }}" class="d-grid">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-danger d-flex justify-content-center waves-effect waves-light">
                            <small class="align-middle">Keluar</small>
                            <i class="ri-logout-box-r-line ms-2 ri-16px"></i>
                        </button>
                    </form>
                    </div>
                </li>
            </ul>
        </li>
        <!-- navbar button: End -->
    </ul>
    <!-- Toolbar: End -->
    </div>
</nav>
<!-- Navbar: End -->
