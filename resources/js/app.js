import Alpine from "alpinejs";
import SignaturePad from "signature_pad";
import Swal from "sweetalert2";

window.Alpine = Alpine;

const WAKE_DISTANCE_PX = 10;

const FULLSCREEN_KEY = 'efo-display-fullscreen';

const SUBMIT_FAILED = 'Terjadi kesalahan. Silakan coba lagi atau hubungi petugas.';
const SUBMIT_THROTTLED = 'Terlalu banyak pengiriman. Tunggu sebentar, lalu coba lagi.';
const SUBMIT_OFFLINE = 'Tidak terhubung ke server. Periksa jaringan, lalu coba lagi.';

Alpine.data('displayScreen', (statusUrl, waitingKey = null, notice = null, reloadKey = null, clearFormKey = null, idleMinutes = 5, confirmationSeconds = 5) => ({
    screensaver: false,
    confirmed: false,
    confirmTimer: null,
    errors: {},
    formError: null,
    fullscreen: document.fullscreenElement !== null,
    canFullscreen: document.fullscreenEnabled,
    leaving: false,
    offline: false,
    submitting: false,
    idleTimer: null,
    idleMs: idleMinutes * 60 * 1000,
    clearFormKey,

    start(){
        if (notice) {
            Swal.fire({
                icon: 'info',
                iconColor: '#1E3A8A',
                titleText: notice.title,
                text: notice.text,
                timer: 6000,
                timerProgressBar: true,
                showConfirmButton: false,
                customClass: {
                    popup: 'swal-display',
                    title: 'swal-display-title',
                    htmlContainer: 'swal-display-text',
                    timerProgressBar: 'swal-display-progress',
                },
            });
        }

        window.addEventListener('beforeunload', () => { this.leaving = true; });

        document.addEventListener('fullscreenchange', () => {
            this.fullscreen = document.fullscreenElement !== null;

            // Esc by the officer means "stop"; leaving the page does not.
            if (!this.fullscreen && !this.leaving) {
                localStorage.removeItem(FULLSCREEN_KEY);
            }
        });

        this.restoreFullscreen();
        this.watchActivity();
        this.poll();
        setInterval(() => this.poll(), 3000);
    },

    resetIdleTimer(){
        clearTimeout(this.idleTimer);
        this.idleTimer = setTimeout(() => { this.screensaver = true }, this.idleMs);
    },

    wake(){
        this.screensaver = false;
        this.resetIdleTimer();
    },

    watchActivity(){
        ['pointerdown', 'keydown', 'wheel'].forEach((event) => {
            window.addEventListener(event, () => {
                if (!this.screensaver) {
                    this.resetIdleTimer();
                }
            }, {passive: true});
        });

        let anchor = null;

        window.addEventListener('pointermove', (event) => {
            if (!this.screensaver) {
                anchor = {x: event.clientX, y: event.clientY};
                this.resetIdleTimer();
                return;
            }

            if (event.pointerType !== 'mouse') {
                return;
            }

            if (anchor === null) {
                anchor = {x: event.clientX, y: event.clientY};
                return;
            }

            if (Math.hypot(event.clientX - anchor.x, event.clientY - anchor.y) >= WAKE_DISTANCE_PX) {
                this.wake();
            }
        }, {passive: true});

        this.resetIdleTimer();
    },

    enterFullscreen(){
        localStorage.setItem(FULLSCREEN_KEY, '1');
        document.documentElement.requestFullscreen().catch(() => {});
    },

    // The Fullscreen API ends on every page change (submit, reload), and a
    // browser only grants it during a user gesture, so it comes back on the
    // first click, tap or key press of the next page.
    restoreFullscreen(){
        if (!this.canFullscreen || localStorage.getItem(FULLSCREEN_KEY) !== '1') {
            return;
        }

        const events = ['click', 'keydown', 'touchend'];
        const stop = () => events.forEach((name) => window.removeEventListener(name, restore, true));
        const restore = () => {
            if (document.fullscreenElement !== null) {
                stop();
                return;
            }

            document.documentElement.requestFullscreen().then(stop).catch(() => {});
        };

        events.forEach((name) => window.addEventListener(name, restore, true));
    },

    clearForm(){
        const form = this.$refs.guestForm;

        if (!form) {
            return;
        }

        form.querySelectorAll('input:not([type="hidden"]), textarea').forEach((field) => {
            if (field.type === 'radio' || field.type === 'checkbox') {
                field.checked = false;
            } else {
                field.value = '';
            }
        });
        form.querySelectorAll('select').forEach((field) => { field.selectedIndex = 0; });
        document.querySelectorAll('[data-display-error]').forEach((el) => el.remove());

        this.errors = {};
        this.formError = null;

        window.dispatchEvent(new CustomEvent('display-clear-form'));
    },

    // Sends the guest form without leaving the page, so a fullscreen display
    // stays fullscreen. The server answers JSON (DisplayController::storeVisit()).
    async submitVisit(event){
        const form = event.target;

        if (this.submitting) {
            return;
        }

        this.submitting = true;
        this.errors = {};
        this.formError = null;
        document.querySelectorAll('[data-display-error]').forEach((el) => el.remove());

        let response;

        try {
            response = await fetch(form.action, {
                method: 'POST',
                headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                body: new FormData(form),
            });
        } catch {
            this.submitting = false;
            this.formError = SUBMIT_OFFLINE;
            return;
        }

        this.submitting = false;

        if (response.ok) {
            this.showConfirmation();
            return;
        }

        if (response.status === 422) {
            this.errors = (await response.json().catch(() => ({}))).errors ?? {};
            return;
        }

        // 409: a signature request is waiting; 403: this browser is no longer the display.
        if (response.status === 409 || response.status === 403) {
            window.location.reload();
            return;
        }

        this.formError = response.status === 429 ? SUBMIT_THROTTLED : SUBMIT_FAILED;

        // 419: the CSRF token went stale; the next poll hands out a fresh one.
        if (response.status === 419) {
            this.poll();
        }
    },

    showConfirmation(){
        document.activeElement?.blur();
        this.clearForm();
        this.confirmed = true;
        clearTimeout(this.confirmTimer);
        this.confirmTimer = setTimeout(() => {
            this.confirmed = false;
            this.resetIdleTimer();
        }, confirmationSeconds * 1000);
    },


    async poll(){
        if (this.submitting){
            return;
        }
        
        try {
            const response = await fetch(statusUrl, {headers: {Accept: 'application/json'}});

            if (response.status === 403) {
                window.location.reload();
                return;
            }

            if (!response.ok){
                throw new Error(`HTTP ${response.status}`);
            }
            
            const data = await response.json();

            if (data.csrf_token){
                this.$root.querySelectorAll('input[name="_token"]').forEach((input) => {
                    input.value = data.csrf_token;
                });
            }
    
            if ((data.waiting_key ?? null) !== waitingKey){
                window.location.reload();
                return;
            }

            if ((data.reload_key ?? null) !== reloadKey){
                window.location.reload();
                return;
            }

            if ((data.clear_form_key ?? null) !== this.clearFormKey){
                this.clearFormKey = data.clear_form_key ?? null;
                this.clearForm();
            }
            
            this.offline = false;
        } catch {
            this.offline = true;
        }


    },
}))

Alpine.data('signaturePad', (initial = null) => ({
    pad: null,
    value: initial ?? '',

    init(){
        this.pad = new SignaturePad(this.$refs.canvas, {
            penColor: 'rgb(0, 0, 0)',
            backgroundColor: 'rgb(255, 255, 255)',
        });

        this.pad.addEventListener('endStroke', () => {
            this.value = this.pad.toDataURL('image/png');
        });

        this.$el.closest('form')?.addEventListener('reset', () => this.clear());
        window.addEventListener('resize', () => this.resize());
        this.$nextTick(() => this.resize());
        window.addEventListener('display-clear-form', () => this.clear());
    },

    resize(){
        const canvas = this.$refs.canvas;

        if (canvas.offsetWidth === 0) {
            return;
        }

        const ratio = Math.max(window.devicePixelRatio || 1, 1);
        canvas.width = canvas.offsetWidth * ratio;
        canvas.height = canvas.offsetHeight * ratio;
        canvas.getContext('2d').scale(ratio, ratio);

        this.pad.clear();

        if (this.value) {
            this.pad.fromDataURL(this.value, {ratio});
        }
    },

    clear(){
        this.pad.clear();
        this.value = '';
    },

}))

Alpine.data('signatureCountdown', (seconds) => ({
    endAt: Date.now() + seconds * 1000,
    left: seconds,

    init() {
        setInterval(() => {
            this.left = Math.max(0, Math.ceil((this.endAt - Date.now()) / 1000));
        }, 500);
    },

    get label() {
        const minutes = String(Math.floor(this.left / 60)).padStart(2, '0');
        const secs = String(this.left % 60).padStart(2, '0');

        return `${minutes}:${secs}`;
    },
}))

Alpine.data('slideshow', (total, seconds) => ({
    index: 0,
    timer: null,
    init() {
        this.$watch('screensaver', (on) => (on ? this.play() : this.stop()));
    },
    play() {
        this.stop();
        this.index = 0;
        if (total > 1) {
            this.timer = setInterval(() => { this.index = (this.index + 1) % total; }, seconds * 1000);
        }
    },
    stop() {
        clearInterval(this.timer);
        this.timer = null;
    },
}));

Alpine.start();


