<template>
    <section class="surface-card p-5">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-readable-accent">System</p>
                <h1 class="mt-1 text-2xl font-bold text-primary">{{ $t('Mail-Zentrale') }}</h1>
                <p class="mt-2 max-w-3xl text-sm text-secondary">
                    Überwache Versand, Warteschlange, Fehler und Absender-Regeln für transaktionale E-Mails.
                </p>
            </div>
            <div class="rounded-lg border border-border bg-bg px-4 py-3 text-sm text-secondary">
                Lokale Tests werden als Log-Mail behandelt, solange echte Mails lokal deaktiviert sind.
            </div>
        </div>
    </section>
</template>
