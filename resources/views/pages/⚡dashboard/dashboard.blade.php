<div>
    <div class="mb-6">
        <flux:heading size="xl" level="1">Dashboard Utama</flux:heading>
        <flux:subheading>Selamat datang kembali, {{ auth()->user()->name }}!</flux:subheading>
    </div>

    <!-- Area Kosong untuk Modul Router Berikutnya -->
    <flux:card class="flex flex-col items-center justify-center border-2 border-dashed p-12 text-center">
        <flux:icon.server class="mb-3 size-12 text-zinc-400" />
        <flux:heading size="lg">Belum ada Router yang Terhubung</flux:heading>
        <flux:subheading class="mt-1">Modul manajemen router dan pengaturan API akan segera kita pasang di sini.
        </flux:subheading>
    </flux:card>
</div>
