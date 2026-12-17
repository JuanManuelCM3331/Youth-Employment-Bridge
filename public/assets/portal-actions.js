// Las acciones de edición comparten el mismo contrato en todos los paneles.
(() => {
    'use strict';

    const navigation = new Set(['login', 'logout', 'register', 'register_company']);
    const pending = new WeakSet();
    const container = document.getElementById('yeb-push-toast-container');

    function notice(message, error = false) {
        const card = document.createElement('div');
        card.className = 'yeb-notice' + (error ? ' is-error' : '');
        const icon = document.createElement('span');
        icon.setAttribute('aria-hidden', 'true');
        icon.textContent = error ? '!' : '✓';
        const text = document.createElement('p');
        text.setAttribute('role', error ? 'alert' : 'status');
        const close = document.createElement('button');
        close.type = 'button';
        close.setAttribute('aria-label', 'Cerrar aviso');
        close.textContent = '×';
        card.append(icon, text, close);
        container.querySelector('.yeb-notice')?.remove();
        container.prepend(card);
        text.textContent = message;

        let timer;
        const pause = () => clearTimeout(timer);
        const resume = () => {
            pause();
            timer = setTimeout(() => card.remove(), error ? 8500 : 4500);
        };
        close.addEventListener('click', () => card.remove());
        card.addEventListener('mouseenter', pause);
        card.addEventListener('mouseleave', resume);
        card.addEventListener('focusin', pause);
        card.addEventListener('focusout', resume);
        resume();
    }

    document.addEventListener('yeb:notice', event => notice(event.detail.message, event.detail.error));
    document.addEventListener('click', async event => {
        if (!event.target.closest('[data-copy-link]')) return;
        try {
            await navigator.clipboard.writeText(location.href);
            notice('Enlace copiado al portapapeles.');
        } catch {
            notice('No se pudo copiar el enlace. Puedes copiarlo desde la barra de dirección.', true);
        }
    });

    // Actualizar solo el bloque que depende del cambio. Se mantienen los demás
    // formularios, los filtros locales, la URL y la posición de la página.
    function region(action, form) {
        switch (action) {
            case 'send_message': return '#chat-messages-container';
            case 'upload_cv':
            case 'delete_cv': return '#profile-documents';
            case 'save_profile': return '#profile-summary, [data-account-name]';
            case 'upload_minor_documents': return '#minor-documents';
            case 'mark_notification_read':
            case 'mark_all_notifications_read': return '#contenido .application-list, a[title="Notificaciones"]';
            case 'create_job':
            case 'update_job':
            case 'close_job': return '#company-jobs-list';
            case 'update_application': return '#' + form.closest('article').id;
            case 'admin_create_admin': return '#admin-accounts';
            default: return action.startsWith('admin_') ? '#admin-tab-content' : null;
        }
    }

    async function refresh(selector) {
        if (!selector) return;
        const response = await fetch(location.href, { cache: 'no-store', redirect: 'error' });
        if (!response.ok) throw new Error();
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const current = document.querySelectorAll(selector);
        const next = page.querySelectorAll(selector);
        if (!current.length || current.length !== next.length) throw new Error();

        current.forEach((old, index) => {
            const fresh = next[index];
            // Los filtros administrativos son locales y sus funciones ya están cargadas.
            fresh.querySelectorAll('script').forEach(script => script.remove());
            const search = old.querySelector('input[id$="SearchInput"]');
            const focused = search && search === document.activeElement;
            const table = old.querySelector('table')?.parentElement;
            const scrollLeft = table?.scrollLeft;
            old.replaceWith(fresh);
            if (search) {
                const input = fresh.querySelector('input[id$="SearchInput"]');
                if (input) {
                    input.value = search.value;
                    input.dispatchEvent(new Event('keyup'));
                    if (focused) input.focus({ preventScroll: true });
                    const updatedTable = fresh.querySelector('table');
                    if (table && updatedTable) updatedTable.parentElement.scrollLeft = scrollLeft;
                }
            }
            if (fresh.id === 'chat-messages-container') fresh.scrollTop = fresh.scrollHeight;
        });
    }

    document.addEventListener('submit', async event => {
        const form = event.target;
        if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.method !== 'post') return;
        const url = new URL(form.action);
        const action = url.searchParams.get('action');
        if (!action || navigation.has(action) || url.origin !== location.origin || form.target ||
            event.submitter?.hasAttribute('formaction') || event.submitter?.hasAttribute('formtarget')) return;

        event.preventDefault();
        if (pending.has(form)) return;
        const data = new FormData(form);
        const button = event.submitter;
        if (button?.name) data.append(button.name, button.value);
        pending.add(form);
        form.setAttribute('aria-busy', 'true');
        if (button) button.disabled = true;
        try {
            const response = await fetch(url, {
                method: 'POST',
                body: data,
                headers: { 'X-YEB-Action': 'inline', 'Accept': 'application/json' }
            });
            if (response.redirected && new URL(response.url).searchParams.get('action') === 'login') {
                location.assign(response.url);
                return;
            }
            const result = await response.json();
            if (!response.ok || result.success !== true) {
                notice(result.message || 'No se pudo realizar la acción.', true);
                return;
            }

            notice(result.message);
            if (['change_password', 'upload_cv', 'create_job', 'admin_create_admin'].includes(action)) {
                form.reset();
            }
            if (action === 'save_profile' && form.elements.profile_photo) form.elements.profile_photo.value = '';
            if (action === 'send_message' && form.elements.message.value === data.get('message')) {
                form.elements.message.value = '';
            }
            document.dispatchEvent(new CustomEvent('yeb:action', {
                detail: { action, jobId: data.get('job_id'), saved: result.saved, notificationId: result.notificationId }
            }));
            try {
                await refresh(region(action, form));
            } catch {
                notice(result.message + ' Recarga la vista para ver los cambios.', true);
            }
        } catch {
            // No reenviar un POST si se perdió la respuesta. Podría haberse procesado.
            notice('No se pudo confirmar la acción. Comprueba el resultado antes de repetirla.', true);
        } finally {
            pending.delete(form);
            form.removeAttribute('aria-busy');
            if (button) button.disabled = false;
        }
    });
})();
