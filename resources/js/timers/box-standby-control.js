export function setupBoxStandbyControls(request) {
    document.querySelectorAll('[data-box-standby-control]').forEach(control => {
        const button = control.querySelector('button');
        const feedback = control.querySelector('[role="status"]');
        const url = control.dataset.boxStandbyControl;
        let active = control.dataset.standbyActive === '1';
        let saving = false;
        let reading = false;
        let revision = 0;

        function render(confirmed) {
            active = confirmed;
            control.dataset.standbyActive = confirmed ? '1' : '0';
            button.textContent = confirmed ? 'Sair da tela de espera' : 'Exibir tela de espera';
        }

        async function refresh() {
            if (document.hidden || control.closest('[hidden]') || saving || reading) return;
            const requestedRevision = revision;
            reading = true;
            try {
                const state = await request(url);
                if (requestedRevision === revision && typeof state.active === 'boolean') render(state.active);
            } catch {
                // The next poll can recover the last confirmed state.
            } finally {
                reading = false;
            }
        }

        button.addEventListener('click', async () => {
            if (saving) return;
            const desired = !active;
            saving = button.disabled = true;
            revision++;
            feedback.textContent = 'Confirmando com o servidor…';
            try {
                const payload = {active: desired};
                if (desired && control.dataset.standbySessionId) payload.session_id = control.dataset.standbySessionId;
                const state = await request(url, 'PUT', payload);
                if (state.active !== desired) throw new Error();
                render(state.active);
                feedback.textContent = active ? 'Tela de espera ativada.' : 'Tela de espera desativada.';
            } catch {
                feedback.textContent = 'Não foi possível confirmar a mudança na TV. Tente novamente.';
            } finally {
                saving = button.disabled = false;
            }
            void refresh();
        });

        const interval = Math.max(1500, Number(control.dataset.standbyPollMs) || 1500);
        setInterval(refresh, interval);
        document.addEventListener('visibilitychange', refresh);
        void refresh();
    });
}
