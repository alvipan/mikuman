<div class="w-full max-w-md p-6">
    <flux:card class="space-y-6">
        <div>
            <flux:heading size="xl">Masuk Aplikasi</flux:heading>
            <flux:subheading>Silakan masukkan akun admin internalmu.</flux:subheading>
        </div>

        <form wire:submit="login" class="space-y-4">
            <flux:input wire:model="email" label="Email" type="email" placeholder="admin@local.test" required />

            <flux:input wire:model="password" label="Password" type="password" placeholder="••••••••" required />

            <div class="flex items-center justify-between">
                <flux:checkbox wire:model="remember" label="Ingat saya" />
            </div>

            <flux:button type="submit" variant="primary" class="w-full">
                Masuk
            </flux:button>
        </form>
    </flux:card>
</div>
