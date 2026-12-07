<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Absensi Karyawan</title>
    <link rel="stylesheet" href="{{ asset('assets/dashboard/assets/vendors/mdi/css/materialdesignicons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/dashboard/assets/vendors/css/vendor.bundle.base.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/dashboard/assets/css/style.css') }}">
    @livewireStyles
</head>
<body class="bg-light">
    <main class="container py-4">
        @livewire('attendance.⚡dashboard')
    </main>
    @livewireScripts
</body>
</html>
