{{-- Sidebar of every office page: only the parts this account may see (Hak Akses Dashboard). --}}
@php
    $me = auth()->user();
    $dash = route('dashboard');
    $groups = [
        ['id' => 'menu-booth', 'title' => 'Booth', 'icon' => 'mdi-camera', 'links' => [
            ['Kondisi Mesin', 'machines', $dash.'#kondisi-mesin'],
            ['Sisa Kode CGV', 'cgv_codes', $dash.'#sisa-kode-cgv'],
            ['Cek Frame', 'frames_check', route('frames.check')],
        ]],
        ['id' => 'menu-sales', 'title' => 'Penjualan', 'icon' => 'mdi-chart-bar', 'links' => [
            ['Sales &amp; Order', $me->canSee('sales_summary') ? 'sales_summary' : 'orders_table', $dash.'#penjualan'],
            ['Customer per Outlet', 'customer_outlet', $dash.'#customer-outlet'],
            ['Export Order', 'export_orders', route('orders.export')],
            ['Export Pemakaian Kode', 'export_code_usage', route('booth-usage.export')],
        ]],
        ['single' => ['Marketing Insights', 'marketing_insights', $dash.'#marketing-insights', 'mdi-chart-line']],
        ['single' => ['Generate Kode', 'key_generator', $dash.'#generate-kode', 'mdi-key-variant']],
        ['id' => 'menu-absen', 'title' => 'Absensi', 'icon' => 'mdi-calendar-check', 'links' => [
            ['Rekap Absensi', 'absensi', route('attendance.dashboard')],
            ['Pantau Hari Ini', 'absensi_monitor', route('attendance.monitor')],
        ]],
        ['single' => ['Status Server', 'server_status', $dash.'#status-server', 'mdi-server']],
    ];
@endphp
        <nav class="sidebar sidebar-offcanvas" id="sidebar">
          <ul class="nav">
            <li class="nav-item nav-profile">
              <a href="#" class="nav-link">
                <div class="nav-profile-image">
                  <img src="{{ asset('assets/dashboard/assets/images/faces/face1.png') }}" alt="profile" />
                  <span class="login-status online"></span>
                  <!--change to offline or busy as needed-->
                </div>
                <div class="nav-profile-text d-flex flex-column">
                  <span class="font-weight-bold mb-2">{{auth()->user()->name}}</span>
                  <span class="text-secondary text-small">Project Manager</span>
                </div>
                <i class="mdi mdi-bookmark-check text-success nav-profile-badge"></i>
              </a>
            </li>
            @if (app(\App\Services\DashboardAccess::class)->seesDashboard($me))
            <li class="nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
              <a class="nav-link" href="{{ $dash }}">
                <span class="menu-title">Dashboard</span>
                <i class="mdi mdi-home menu-icon"></i>
              </a>
            </li>
            @endif
            @foreach ($groups as $group)
              @if (isset($group['single']))
                @php [$label, $section, $href, $icon] = $group['single']; @endphp
                @if ($me->canSee($section))
                <li class="nav-item">
                  <a class="nav-link" href="{{ $href }}">
                    <span class="menu-title">{{ $label }}</span>
                    <i class="mdi {{ $icon }} menu-icon"></i>
                  </a>
                </li>
                @endif
              @else
                @php $links = array_filter($group['links'], fn (array $l): bool => $me->canSee($l[1])); @endphp
                @if ($links !== [])
                <li class="nav-item">
                  <a class="nav-link" data-bs-toggle="collapse" href="#{{ $group['id'] }}" aria-expanded="false" aria-controls="{{ $group['id'] }}">
                    <span class="menu-title">{{ $group['title'] }}</span>
                    <i class="menu-arrow"></i>
                    <i class="mdi {{ $group['icon'] }} menu-icon"></i>
                  </a>
                  <div class="collapse" id="{{ $group['id'] }}">
                    <ul class="nav flex-column sub-menu">
                      @foreach ($links as [$label, $section, $href])
                        <li class="nav-item"><a class="nav-link" href="{{ $href }}">{!! $label !!}</a></li>
                      @endforeach
                    </ul>
                  </div>
                </li>
                @endif
              @endif
            @endforeach
            @if ($me->isSuperadmin())
            <li class="nav-item pt-3 pb-1 px-4">
              <span class="text-muted small fw-bold text-uppercase">Pengaturan</span>
              <span class="badge badge-gradient-primary ms-1" style="font-size:10px">Superadmin</span>
            </li>
            <li class="nav-item {{ request()->routeIs('office-users.*') ? 'active' : '' }}">
              <a class="nav-link" href="{{ route('office-users.index') }}">
                <span class="menu-title">Pengguna Kantor</span>
                <i class="mdi mdi-account-multiple-plus menu-icon"></i>
              </a>
            </li>
            <li class="nav-item {{ request()->routeIs('code-batches.*') ? 'active' : '' }}">
              <a class="nav-link" href="{{ route('code-batches.index') }}">
                <span class="menu-title">Bulk Kode</span>
                <i class="mdi mdi-ticket-confirmation menu-icon"></i>
              </a>
            </li>
            <li class="nav-item {{ request()->routeIs('dashboard-access.*') ? 'active' : '' }}">
              <a class="nav-link" href="{{ route('dashboard-access.index') }}">
                <span class="menu-title">Hak Akses Dashboard</span>
                <i class="mdi mdi-shield-key menu-icon"></i>
              </a>
            </li>
            @endif
            <li class="nav-item">
              <a class="nav-link" href="{{ route('customer.logout') }}">
                <span class="menu-title">Keluar</span>
                <i class="mdi mdi-logout menu-icon"></i>
              </a>
            </li>
          </ul>
        </nav>
