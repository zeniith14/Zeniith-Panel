import { Camera, CameraDirection, CameraResultType, CameraSource, type CameraPhoto } from '@capacitor/camera';
import { BackgroundGeolocation } from '@gachlab/capacitor-background-geolocation';
import './styles.css';

type Material = { id: number; name: string; quantity?: string; required: boolean; checked: boolean };
type WorkOrder = { id: number; code: string; title: string; field_status: string; materials: Material[] };
// Indirizzo del pannello: si imposta con VITE_API_URL (vedi .env.example).
const api = `${(import.meta.env.VITE_API_URL || 'http://localhost:8000').replace(/\/+$/, '')}/api/technician`;
const workflow = [['Presa in carico', 'taken_over'], ['Preparazione e controllo materiali', 'materials'], ['Impostazione destinazione', 'destination_set'], ['Partenza', 'departed'], ['Arrivo dal cliente', 'arrived'], ['Foto cantiere', 'site_photo'], ['Conferma eseguibilità', 'operable'], ['Avvio lavorazione', 'started'], ['Foto avanzamento', 'progress_photo'], ['Pausa / ripresa', 'paused'], ['Test fisici', 'physical_test'], ['Test funzionali', 'functional_test'], ['Foto dei test', 'test_photo'], ['Firma cliente', 'customer_signature'], ['Chiusura definitiva / continua W.O.', 'completed']] as const;
const states = ['assigned', 'checked_in', 'taken_over', 'destination_set', 'departed', 'arrived', 'operable', 'working', 'paused', 'completed'];
let token = localStorage.getItem('zeniith_mobile_token') ?? '';
let workOrder: WorkOrder | null = null;
let technicianName = '';
let signed = false;
let presencePhoto: CameraPhoto | null = null;
let gpsActive = false;
let attendanceSigned = false;
let attendancePhoto: CameraPhoto | null = null;

const get = <T extends Element>(selector: string): T => { const element = document.querySelector<T>(selector); if (!element) throw new Error(`Elemento mancante: ${selector}`); return element; };
const canvas = get<HTMLCanvasElement>('#signature');
const attendanceCanvas = get<HTMLCanvasElement>('#attendance-signature');
const canvasContext = canvas.getContext('2d');
if (!canvasContext) throw new Error('Firma non supportata.');
const context: CanvasRenderingContext2D = canvasContext;
const attendanceCanvasContext = attendanceCanvas.getContext('2d');
if (!attendanceCanvasContext) throw new Error('Firma non supportata.');
const attendanceContext: CanvasRenderingContext2D = attendanceCanvasContext;
const checkIn = get<HTMLButtonElement>('#check-in');
const startShift = get<HTMLButtonElement>('#start-shift');

function headers(): HeadersInit { return { Accept: 'application/json', Authorization: `Bearer ${token}` }; }
async function requestFirstLaunchPermissions(): Promise<void> {
  const status = get('#connection');
  const tracker = BackgroundGeolocation();
  const steps: Array<[string, () => Promise<unknown>]> = [
    ['fotocamera', () => Camera.requestPermissions({ permissions: ['camera'] })],
    ['posizione', () => tracker.permissions.request()],
    ['notifiche', () => tracker.permissions.requestNotifications()],
    ['attività fisica', () => tracker.permissions.requestActivity()],
    ['posizione in background', () => tracker.permissions.requestBackground()],
  ];
  const failed: string[] = [];
  for (const [label, step] of steps) {
    try { await step(); } catch { failed.push(label); }
  }
  status.textContent = failed.length === 0 ? 'Dispositivo configurato. Accedi per iniziare.' : `Consenti ${failed.join(', ')} per usare tutte le funzioni dell’app.`;
}
function position(): number { return workOrder === null ? -1 : states.indexOf(workOrder.field_status); }
function resizeCanvas(): void { const ratio = devicePixelRatio || 1; for (const [target, targetContext] of [[canvas, context], [attendanceCanvas, attendanceContext]] as const) { const box = target.getBoundingClientRect(); target.width = box.width * ratio; target.height = box.height * ratio; targetContext.setTransform(ratio, 0, 0, ratio, 0, 0); targetContext.lineWidth = 2.5; targetContext.lineCap = 'round'; targetContext.lineJoin = 'round'; } }
function syncCheckIn(): void { checkIn.disabled = !(signed && presencePhoto && gpsActive && workOrder); }
function syncShiftStart(): void { startShift.disabled = !(attendanceSigned && attendancePhoto); }
function showAttendance(): void { get('#login-card').setAttribute('hidden', ''); get('#home').setAttribute('hidden', ''); get('#check-in-card').setAttribute('hidden', ''); get('#workflow').setAttribute('hidden', ''); get('#back-home').setAttribute('hidden', ''); get('#attendance-card').removeAttribute('hidden'); get('#work-order-code').textContent = 'Inizio turno'; get('#work-order-title').textContent = 'Timbra per accedere agli interventi assegnati.'; resizeCanvas(); }
function showHome(): void {
  get('#login-card').setAttribute('hidden', '');
  get('#check-in-card').setAttribute('hidden', '');
  get('#workflow').setAttribute('hidden', '');
  get('#attendance-card').setAttribute('hidden', '');
  get('#home').removeAttribute('hidden');
  get('#back-home').setAttribute('hidden', '');
  get('#work-order-code').textContent = 'Area Tecnici';
  get('#work-order-title').textContent = 'Interventi, verifiche e rapporti in un unico posto.';
}
function activateWorkflow(): void {
  if (!workOrder) return;
  get('#home').setAttribute('hidden', '');
  get('#back-home').removeAttribute('hidden');
  get('#work-order-code').textContent = workOrder.code;
  get('#work-order-title').textContent = workOrder.title;
  get('#check-in-card').removeAttribute('hidden');
  get('#workflow').removeAttribute('hidden');
  resizeCanvas();
}
function renderHome(): void {
  get('#home-greeting').textContent = technicianName ? `Ciao, ${technicianName}` : 'Bentornato';
  get('#home-date').textContent = new Intl.DateTimeFormat('it-IT', { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date());
  get('#order-count').textContent = workOrder ? '1' : '0';
  get<HTMLButtonElement>('#open-work-order').disabled = workOrder === null;
  get('#work-order-summary').innerHTML = workOrder
    ? `<div class="work-order-card"><span class="order-icon">⚡</span><span><strong>${workOrder.code} · ${workOrder.title}</strong><small>Intervento assegnato · apri per iniziare</small></span><span class="status-label">${workOrder.field_status}</span></div>`
    : '<p class="empty-state">Nessun work order aperto assegnato al momento.</p>';
}
function render(): void {
  if (!workOrder) { return; }
  const order = workOrder;
  get('#work-order-code').textContent = order.code;
  get('#work-order-title').textContent = order.title;
  get('#workflow').innerHTML = workflow.map(([label, event], index) => {
    const enabled = event === 'materials' || event === 'destination_set' ? position() >= 2 : index <= position() - 1;
    if (event === 'materials') { return `<article class="step"><h3>${index + 1}. ${label}</h3><p>Il controllo è registrato e non blocca la partenza.</p>${order.materials.map(material => `<label><input class="material" data-material-id="${material.id}" type="checkbox" ${material.checked ? 'checked' : ''} ${enabled ? '' : 'disabled'}> ${material.name}${material.quantity ? ` · ${material.quantity}` : ''}</label>`).join('')}<button data-event="materials" ${enabled ? '' : 'disabled'}>Registra controllo materiali</button></article>`; }
    const title = event === 'paused' && order.field_status === 'paused' ? 'Riprendi lavorazione' : event === 'completed' ? 'Chiudi definitivamente' : `Registra ${label.toLowerCase()}`;
    return `<article class="step"><h3>${index + 1}. ${label}</h3>${event === 'operable' ? '<p>Se non eseguibile, riprogramma senza avviare la lavorazione.</p>' : ''}<button data-event="${event}" ${enabled ? '' : 'disabled'}>${title}</button>${event === 'operable' ? `<button class="secondary" data-event="not_operable" ${enabled ? '' : 'disabled'}>Non eseguibile · riprogramma</button>` : ''}</article>`;
  }).join('');
}
async function request(path: string, options: RequestInit = {}): Promise<Response> { return fetch(`${api}${path}`, { ...options, headers: { ...headers(), ...options.headers } }); }
async function loadAssignedWorkOrder(): Promise<void> {
  const response = await request('/work-orders');
  if (!response.ok) { throw new Error('Impossibile caricare i work order.'); }
  const payload = await response.json() as { data: WorkOrder[] };
  workOrder = payload.data.find(order => !['completed', 'rescheduled'].includes(order.field_status)) ?? payload.data[0] ?? null;
  const shiftResponse = await request('/shift/current');
  if (!shiftResponse.ok) { throw new Error('Impossibile caricare lo stato del turno.'); }
  const shiftPayload = await shiftResponse.json() as { data: unknown | null };
  if (shiftPayload.data === null) { showAttendance(); return; }
  showHome();
  renderHome();
  if (!workOrder) { get('#connection').textContent = 'Nessun work order assegnato.'; }
}
async function capturePhoto(front = false): Promise<CameraPhoto | null> { try { return await Camera.getPhoto({ quality: 70, resultType: CameraResultType.Uri, source: CameraSource.Camera, direction: front ? CameraDirection.Front : CameraDirection.Rear }); } catch { return null; } }
async function sendEvent(type: string, payload: Record<string, unknown> = {}): Promise<number | null> {
  if (!workOrder) return null;
  const response = await request(`/work-orders/${workOrder.id}/events`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ type, payload, occurred_at: new Date().toISOString() }) });
  if (!response.ok) { get('#connection').textContent = 'Azione non registrata: controlla la connessione e lo stato del work order.'; return null; }
  const data = await response.json() as { data: { id: number; field_status: string } };
  workOrder.field_status = data.data.field_status;
  return data.data.id;
}
async function uploadPhoto(photo: CameraPhoto, eventId: number): Promise<void> {
  if (!workOrder || !photo.webPath) return;
  const blob = await (await fetch(photo.webPath)).blob();
  const formData = new FormData(); formData.append('event_id', String(eventId)); formData.append('photo', blob, `foto-${eventId}.jpg`);
  const response = await request(`/work-orders/${workOrder.id}/attachments`, { method: 'POST', body: formData });
  if (!response.ok) get('#connection').textContent = 'Evento registrato, ma foto non caricata: riprova.';
}
async function sendPhotoEvent(type: string): Promise<void> { const photo = await capturePhoto(); if (!photo) return; const eventId = await sendEvent(type); if (eventId !== null) await uploadPhoto(photo, eventId); render(); }

function startAttendanceSignature(clientX: number, clientY: number): void { const box = attendanceCanvas.getBoundingClientRect(); attendanceContext.beginPath(); attendanceContext.moveTo(clientX - box.left, clientY - box.top); attendanceContext.lineTo(clientX - box.left + 0.1, clientY - box.top + 0.1); attendanceContext.stroke(); attendanceSigned = true; syncShiftStart(); }
function continueAttendanceSignature(clientX: number, clientY: number): void { if (!attendanceSigned) return; const box = attendanceCanvas.getBoundingClientRect(); attendanceContext.lineTo(clientX - box.left, clientY - box.top); attendanceContext.stroke(); }
attendanceCanvas.addEventListener('touchstart', event => { event.preventDefault(); const touch = event.touches[0]; if (touch) startAttendanceSignature(touch.clientX, touch.clientY); }, { passive: false });
attendanceCanvas.addEventListener('touchmove', event => { event.preventDefault(); const touch = event.touches[0]; if (touch) continueAttendanceSignature(touch.clientX, touch.clientY); }, { passive: false });
attendanceCanvas.addEventListener('mousedown', event => startAttendanceSignature(event.clientX, event.clientY));
attendanceCanvas.addEventListener('mousemove', event => { if (event.buttons === 1) continueAttendanceSignature(event.clientX, event.clientY); });
get('#clear-attendance-signature').addEventListener('click', () => { attendanceContext.clearRect(0, 0, attendanceCanvas.width, attendanceCanvas.height); attendanceSigned = false; syncShiftStart(); });
get('#take-attendance-photo').addEventListener('click', async () => { try { await Camera.requestPermissions(); const tracker = BackgroundGeolocation(); await tracker.permissions.request(); await tracker.permissions.requestBackground(); attendancePhoto = await capturePhoto(true); get('#attendance-photo-state').textContent = attendancePhoto ? 'Foto di presenza acquisita · accessi configurati' : 'Foto non acquisita'; } catch { get('#attendance-photo-state').textContent = 'Consenti fotocamera e posizione per iniziare il turno'; } syncShiftStart(); });
startShift.addEventListener('click', async () => { if (!attendancePhoto?.webPath) return; const blob = await (await fetch(attendancePhoto.webPath)).blob(); const formData = new FormData(); formData.append('signature', attendanceCanvas.toDataURL('image/png')); formData.append('photo', blob, 'presenza-turno.jpg'); const response = await request('/shift/start', { method: 'POST', body: formData }); if (!response.ok) { get('#connection').textContent = 'Timbratura non registrata: riprova.'; return; } get('#connection').textContent = 'Turno avviato e timbratura registrata.'; showHome(); renderHome(); });
canvas.addEventListener('pointerdown', event => { const box = canvas.getBoundingClientRect(); canvas.setPointerCapture(event.pointerId); context.beginPath(); context.moveTo(event.clientX - box.left, event.clientY - box.top); signed = true; syncCheckIn(); });
canvas.addEventListener('pointermove', event => { if (!signed) return; const box = canvas.getBoundingClientRect(); context.lineTo(event.clientX - box.left, event.clientY - box.top); context.stroke(); });
get('#clear-signature').addEventListener('click', () => { context.clearRect(0, 0, canvas.width, canvas.height); signed = false; syncCheckIn(); });
get('#take-presence-photo').addEventListener('click', async () => { presencePhoto = await capturePhoto(true); get('#photo-state').textContent = presencePhoto ? 'Foto di presenza acquisita' : 'Foto annullata'; syncCheckIn(); });
get('#start-location').addEventListener('click', async () => { try { const tracker = BackgroundGeolocation(); await tracker.permissions.request(); await tracker.permissions.requestBackground(); await tracker.configure({ location: { accuracy: 'high', distanceFilter: 25, interval: 30000 }, notification: { enabled: true, channel: 'zeniith-tracking', title: 'Zeniith Tecnici', text: 'GPS attivo per il turno', foreground: true }, survival: { stopOnTerminate: false, startOnBoot: true, restartOnKill: true, showsBackgroundLocationIndicator: true } }); tracker.locations.on(location => { void sendEvent('location', { latitude: location.latitude, longitude: location.longitude, accuracy: location.accuracy, recorded_at: location.time }); }); await tracker.tracking.start(); gpsActive = true; get('#location-state').textContent = 'GPS in background attivo'; } catch { get('#location-state').textContent = 'Autorizzazione GPS necessaria'; } syncCheckIn(); });
checkIn.addEventListener('click', async () => { if (!presencePhoto) return; const eventId = await sendEvent('check_in', { signature: canvas.toDataURL('image/png') }); if (eventId !== null) await uploadPhoto(presencePhoto, eventId); render(); });
get('#workflow').addEventListener('click', async event => { const type = (event.target as HTMLElement).dataset.event; if (!type || !workOrder) return; if (type === 'materials') { const ids = [...document.querySelectorAll<HTMLInputElement>('.material:checked')].map(item => Number(item.dataset.materialId)); await request(`/work-orders/${workOrder.id}/materials`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ material_ids: ids }) }); workOrder.materials.forEach(material => material.checked = ids.includes(material.id)); render(); return; } if (['site_photo', 'progress_photo', 'physical_test', 'functional_test', 'test_photo'].includes(type)) { await sendPhotoEvent(type); return; } if (type === 'destination_set') { await sendEvent(type, { destination: prompt('Destinazione cliente') ?? '' }); } else if (type === 'paused' && workOrder.field_status === 'paused') { await sendEvent('resumed'); } else { await sendEvent(type); } render(); });
get('#open-work-order').addEventListener('click', () => { activateWorkflow(); render(); syncCheckIn(); });
get('#back-home').addEventListener('click', () => { showHome(); renderHome(); });
get<HTMLFormElement>('#login-form').addEventListener('submit', async event => {
  event.preventDefault();

  try {
    const response = await fetch(`${api}/auth/login`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        email: get<HTMLInputElement>('#email').value,
        password: get<HTMLInputElement>('#password').value,
        device_name: 'Zeniith Tecnici',
      }),
    });

    if (!response.ok) {
      const error = await response.json().catch(() => null) as { message?: string } | null;
      get('#connection').textContent = error?.message ?? 'Accesso non riuscito: verifica le credenziali.';

      return;
    }

    const payload = await response.json() as { token: string; user: { name: string } };
    token = payload.token;
    technicianName = payload.user.name;
    localStorage.setItem('zeniith_mobile_token', token);

    try {
      await loadAssignedWorkOrder();
      get('#connection').textContent = 'Accesso eseguito.';
    } catch {
      get('#connection').textContent = 'Accesso eseguito, ma work order non disponibili.';
    }
  } catch {
    get('#connection').textContent = 'Server non raggiungibile: verifica Wi-Fi aziendale e indirizzo del proxy.';
  }
});
window.addEventListener('resize', resizeCanvas); resizeCanvas(); void requestFirstLaunchPermissions(); if (token) void loadAssignedWorkOrder().catch(() => localStorage.removeItem('zeniith_mobile_token'));
