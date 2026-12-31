<?php
use Livewire\Component;
use App\Models\Product;
use App\Models\Order;
use App\Models\User;
use App\Models\OrderItem;
use App\Models\customer;
use App\Models\OrderItemAddon;
use SweetAlert2\Laravel\Traits\WithSweetAlert;
use SweetAlert2\Laravel\Swal;
use Spatie\Browsershot\Browsershot;
use Symfony\Component\Process\Process;
use Illuminate\Process\Exceptions\ProcessFailedException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Auth;
new class extends Component
{
     use WithSweetAlert;
     
    public $email = "";
    public $name = "";
    public $password = "";
    

   public function mount()
{
    
}
public function authenticate()
    {
        $this->validate([
            'password' => ['required'],
        ]);

        $email = trim($this->email);
        $legacyName = trim($this->name);
        $identifier = $email !== '' ? $email : $legacyName;

        if ($identifier === '') {
            $this->addError('email', 'Email atau nama wajib diisi.');
            return;
        }

        $authenticated = Auth::attempt([
            'email' => strtolower($identifier),
            'password' => $this->password,
        ]);

        if (! $authenticated) {
            $authenticated = Auth::attempt([
                'name' => $identifier,
                'password' => $this->password,
            ]);
        }
 
        // Akun kantor yang dinonaktifkan superadmin (Pengguna Kantor) tidak boleh masuk lagi.
        // Karyawan nonaktif sudah ditolak di halaman absen (EnsureKaryawanAccess).
        if ($authenticated && Auth::user()->is_active === false && ! Auth::user()->isKaryawan()) {
            Auth::logout();
            $this->addError('email', 'Akun ini sudah dinonaktifkan. Hubungi superadmin.');

            return;
        }

        if ($authenticated) {
            session()->regenerate();

            $user = Auth::user();

            if ($user->isHrd()) {
                return $this->redirect(route('attendance.dashboard'));
            }

            if ($user->isKaryawan()) {
                return $this->redirect(route('absen'));
            }

            if ($user->isKeyGenerator()) {
                return $this->redirect(route('dashboard'));
            }

            if (in_array($user->outlet, User::ADMIN_OUTLETS, true)) {
                return $this->redirect(route('dashboard'));
            }

            return $this->redirect(route('store'));
        }
 
        // Shown on the form itself (back()->withErrors() never reached this Livewire form).
        $this->addError('email', 'Email/nama atau password salah.');
    }
};
?>
{{-- Login: a printed photo strip (film on the left, form on the right). Styles in resources/views/login.blade.php. --}}
<main class="print">
  <div class="film" aria-hidden="true"><i></i><i></i><i></i><b>NEO PHOTO</b></div>
  <div class="body">
    <img class="logo" src="{{ asset('img/logoNeo.png') }}" alt="NEO PHOTO" width="512" height="77">
    <h1 class="hi">Cheese! Masuk dulu</h1>
    <p class="sub">Akun kantor atau akun outlet.</p>

    <form wire:submit="authenticate" novalidate>
      <div class="f-group">
        <label for="login-id">Email atau nama</label>
        <input id="login-id" type="text" wire:model="email" placeholder="nama@neophoto.id atau nama pengguna"
               autocomplete="username" autocapitalize="none" spellcheck="false" autofocus>
      </div>

      <div class="f-group" x-data="{ show: false }">
        <label for="login-pw">Password</label>
        <div class="pw">
          <input id="login-pw" :type="show ? 'text' : 'password'" type="password" wire:model="password"
                 placeholder="Password" autocomplete="current-password">
          <button type="button" class="eye" @click="show = !show" x-text="show ? 'Tutup' : 'Lihat'"
                  :aria-label="show ? 'Sembunyikan password' : 'Lihat password'">Lihat</button>
        </div>
      </div>

      @if ($errors->any())
        <p class="err" role="alert">{{ $errors->first('email') ?: $errors->first('password') }}</p>
      @endif

      <button type="submit" class="btn" wire:loading.attr="disabled">
        <span wire:loading.remove wire:target="authenticate">MASUK</span>
        <span wire:loading wire:target="authenticate">SEBENTAR…</span>
      </button>
    </form>

    <p class="help">Lupa password? Hubungi superadmin.</p>
  </div>
</main>
