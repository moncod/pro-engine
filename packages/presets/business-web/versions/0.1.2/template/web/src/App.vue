<template>
    <a class="skip" href="#content">Skip to content</a>
    <header class="app-header">
        <nav class="app-nav" aria-label="Primary">
            <RouterLink class="brand" to="/assets">
                <span class="brand-mark" aria-hidden="true">A</span>
                <span
                    >{{ PROJECT_NAME }}<br /><small
                        >ប្រព័ន្ធទ្រព្យសម្បត្តិ</small
                    ></span
                >
            </RouterLink>
            <RouterLink class="nav-link" to="/assets"
                >Assets / ទ្រព្យសម្បត្តិ</RouterLink
            >
        </nav>
    </header>
    <RouterView id="content" />
</template>
<style>
:root {
    font-family:
        'Noto Sans Khmer',
        Inter,
        system-ui,
        -apple-system,
        sans-serif;
    color: #18212f;
    background: #f6f8fb;
    font-synthesis: none;
}
* {
    box-sizing: border-box;
}
body {
    margin: 0;
    min-width: 20rem;
    min-height: 100vh;
    background:
        radial-gradient(circle at top right, #dff7ee 0, transparent 28rem),
        #f6f8fb;
}
a {
    color: #096b50;
    text-underline-offset: 0.2em;
}
a:hover {
    color: #064e3b;
}
.skip {
    position: absolute;
    left: -9999px;
}
.skip:focus {
    z-index: 20;
    top: 0.75rem;
    left: 0.75rem;
    border-radius: 0.5rem;
    background: white;
    padding: 0.65rem 0.9rem;
    box-shadow: 0 10px 25px #0f172a26;
}
.app-header {
    border-bottom: 1px solid #dfe5ec;
    background: #ffffffeb;
    backdrop-filter: blur(12px);
}
.app-nav,
main {
    width: min(100% - 2rem, 72rem);
    margin: auto;
}
.app-nav {
    display: flex;
    min-height: 4.75rem;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
}
.brand {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    color: #172033;
    font-weight: 750;
    line-height: 1.2;
    text-decoration: none;
}
.brand small {
    color: #667085;
    font-size: 0.72rem;
    font-weight: 500;
}
.brand-mark {
    display: grid;
    width: 2.5rem;
    height: 2.5rem;
    place-items: center;
    border-radius: 0.8rem;
    background: #087f5b;
    color: white;
}
.nav-link {
    border-radius: 0.65rem;
    padding: 0.65rem 0.8rem;
    font-size: 0.9rem;
    font-weight: 650;
    text-decoration: none;
}
.nav-link.router-link-active {
    background: #e8f6f1;
}
main {
    padding-block: clamp(2rem, 6vw, 4.5rem);
}
.page-heading {
    display: flex;
    align-items: end;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1.5rem;
}
.eyebrow {
    margin: 0 0 0.35rem;
    color: #087f5b;
    font-size: 0.78rem;
    font-weight: 750;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}
h1 {
    margin: 0;
    color: #101828;
    font-size: clamp(1.75rem, 4vw, 2.4rem);
    letter-spacing: -0.035em;
    line-height: 1.15;
}
.lede {
    margin: 0.55rem 0 0;
    color: #667085;
}
.card {
    border: 1px solid #dfe5ec;
    border-radius: 1rem;
    background: white;
    padding: clamp(1rem, 3vw, 1.5rem);
    box-shadow: 0 12px 32px #0f172a0a;
}
.button,
button {
    display: inline-flex;
    min-height: 2.75rem;
    align-items: center;
    justify-content: center;
    border: 0;
    border-radius: 0.65rem;
    background: #087f5b;
    color: white;
    font: inherit;
    font-weight: 700;
    padding: 0.7rem 1rem;
    text-decoration: none;
    cursor: pointer;
}
.button:hover,
button:hover {
    background: #066549;
    color: white;
}
button:disabled {
    cursor: not-allowed;
    opacity: 0.55;
}
button:focus-visible,
a:focus-visible,
input:focus-visible {
    outline: 3px solid #6ee7b7;
    outline-offset: 2px;
}
.search-form {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 0.6rem;
    margin-bottom: 1.25rem;
}
.field {
    display: grid;
    gap: 0.45rem;
}
.field label,
.field-label {
    color: #344054;
    font-size: 0.88rem;
    font-weight: 650;
}
input {
    min-height: 2.75rem;
    width: 100%;
    border: 1px solid #cbd3dd;
    border-radius: 0.65rem;
    background: white;
    color: #18212f;
    font: inherit;
    padding: 0.65rem 0.8rem;
}
.asset-list {
    display: grid;
    gap: 0.75rem;
    margin: 0;
    padding: 0;
    list-style: none;
}
.asset-link {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    border: 1px solid #e3e8ef;
    border-radius: 0.75rem;
    padding: 1rem;
    color: #18212f;
    text-decoration: none;
}
.asset-link:hover {
    border-color: #8bd2b9;
    background: #f4fbf8;
    color: #18212f;
}
.asset-code {
    color: #087f5b;
    font-size: 0.78rem;
    font-weight: 750;
    letter-spacing: 0.04em;
}
.asset-name {
    display: block;
    margin-top: 0.2rem;
    font-weight: 650;
}
.arrow {
    color: #087f5b;
    font-size: 1.25rem;
}
.status {
    border-radius: 0.75rem;
    background: #f2f4f7;
    color: #475467;
    padding: 1rem;
}
.error {
    border: 1px solid #fecaca;
    border-radius: 0.75rem;
    background: #fef2f2;
    color: #991b1b;
    padding: 0.9rem 1rem;
}
.form-card {
    display: grid;
    max-width: 38rem;
    gap: 1.1rem;
}
.detail-list {
    display: grid;
    gap: 0.35rem;
    margin: 0 0 1.5rem;
}
.detail-list dt {
    color: #667085;
    font-size: 0.82rem;
}
.detail-list dd {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 650;
}
@media (max-width: 40rem) {
    .app-nav {
        align-items: flex-start;
        flex-direction: column;
        padding-block: 0.85rem;
    }
    .page-heading {
        align-items: stretch;
        flex-direction: column;
    }
    .search-form {
        grid-template-columns: 1fr;
    }
}
</style>
