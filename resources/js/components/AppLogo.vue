<template>
    <div class="app-logo">
        <img src="/images/logo.png" alt="" />
        <span>AmoraBambora</span>
    </div>
</template>

<style scoped>
.app-logo {
    display: flex;
    min-width: 0;
    align-items: center;
    gap: 10px;
}

.app-logo img {
    width: 32px;
    height: 36px;
    flex: none;
    object-fit: contain;
}

.app-logo span {
    overflow: hidden;
    color: var(--ui-ink);
    font-family: 'Bricolage Grotesque', Inter, sans-serif;
    font-size: 18px;
    font-weight: 700;
    letter-spacing: -0.02em;
    white-space: nowrap;
}

:global([data-collapsible='icon'] .app-logo span) {
    display: none;
}
</style>
