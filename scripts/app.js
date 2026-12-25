(() => {
  'use strict';
  const KEY = 'forus.v1';
  const config = window.FORUS_CONFIG || { apiUrl: './backend/api.php' };
  const initial = { profile: null, couple: null, tasks: [], sessions: [], activeSession: null };
  let state = readState();
  let filter = 'all';
  let duration = 25 * 60;
  let remaining = duration;
  let timerId = null;
  let toastId;
  let activeRequests = 0;
  let installPrompt = null;
  const $ = (s, root = document) => root.querySelector(s);
  const $$ = (s, root = document) => [...root.querySelectorAll(s)];
  const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

  function readState() { try { return { ...initial, ...JSON.parse(localStorage.getItem(KEY) || '{}') }; } catch { return { ...initial }; } }
  function save() { localStorage.setItem(KEY, JSON.stringify(state)); }
  function showFeedback(message, kind = 'error') {
    const banner = $('#feedback-banner');
    $('#feedback-message').textContent = message;
    banner.classList.toggle('warning', kind === 'warning');
    banner.hidden = false;
  }
  function hideFeedback() { $('#feedback-banner').hidden = true; }
  function toast(message) {
    const isError = /couldn['’]t|failed:|using local copy:/i.test(message);
    if (isError) showFeedback(message); else hideFeedback();
    const node = $('#toast'); node.textContent = message; node.classList.add('show'); clearTimeout(toastId); toastId = setTimeout(() => node.classList.remove('show'), 2600);
  }
  async function api(action, payload = {}) {
    if (!config.apiUrl) return null;
    const accessToken = localStorage.getItem('forus.accessToken');
    if (action !== 'auth.login' && !accessToken) throw new Error('Please sign in again.');
    activeRequests++;
    const indicator = $('#network-heart');
    indicator.hidden = false;
    try {
      const response = await fetch(config.apiUrl, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action, ...(accessToken ? { accessToken } : {}), ...payload }) });
      const responseText = await response.text();
      let body;
      try { body = JSON.parse(responseText); }
      catch {
        const error = new Error(`The backend returned HTML or invalid JSON (HTTP ${response.status}). Check that backend/api.php is reachable and PHP is running.`);
        error.status = response.status;
        throw error;
      }
      if (!response.ok || body.ok === false) {
        const error = new Error(body.error || `Request failed (${response.status})`);
        error.status = response.status;
        if (response.status === 401 && action !== 'auth.login') {
          localStorage.removeItem('forus.accessToken');
          dispatchEvent(new Event('forus:auth-expired'));
        }
        throw error;
      }
      return body.data ?? body;
    } finally {
      activeRequests--;
      indicator.hidden = activeRequests === 0;
    }
  }
  const offline = () => !config.apiUrl;
  function setup() {
    $('#today-label').textContent = new Intl.DateTimeFormat(undefined, { weekday: 'long', month: 'long', day: 'numeric' }).format(new Date()).toUpperCase();
    bindNavigation(); bindTasks(); bindTimer(); bindConnect(); bindSettings(); bindProfile(); bindDialogs(); bindPwa();
    if (state.profile && localStorage.getItem('forus.accessToken')) {
      applyProfile(); render();
      syncSnapshot().catch(error => {
        if (error.status === 401) {
          localStorage.removeItem('forus.accessToken'); state.profile = null; save(); openLogin();
        } else if (!navigator.onLine || error instanceof TypeError) {
          $('#sync-label').textContent = 'Offline · saved on this device';
          showFeedback('You’re offline. Your saved space is still here; changes will sync when you reconnect.', 'warning');
        } else {
          $('#sync-label').textContent = 'Sync needs attention';
          showFeedback(`Could not sync your saved space: ${error.message}`);
        }
      });
    } else openLogin();
    addEventListener('online', () => {
      if (!localStorage.getItem('forus.accessToken')) return;
      syncSnapshot().then(() => toast('Your space is back in sync.')).catch(error => {
        if (error.status === 401) { state.profile = null; save(); openLogin(); }
      });
    });
    addEventListener('forus:auth-expired', () => { state.profile = null; save(); openLogin(); });
    addEventListener('offline', () => { $('#sync-label').textContent = 'Offline · saved on this device'; });
    initScene();
  }
  async function syncSnapshot() {
    const snapshot = await api('profile.get');
    if (!snapshot) return;
    state.profile = snapshot.profile; state.couple = snapshot.couple; state.tasks = snapshot.tasks || []; state.sessions = snapshot.sessions || [];
    save(); render(); hideFeedback();
  }
  function openLogin() {
    if (state.profile) {
      $('#login-name').value = state.profile.name || '';
      $('#login-email').value = state.profile.email || '';
      $('#login-device').value = state.profile.device || '';
    }
    $('#login-dialog').showModal();
  }
  function bindNavigation() {
    $$('[data-nav]').forEach(button => button.addEventListener('click', () => navigate(button.dataset.nav)));
    $('#profile-button').addEventListener('click', () => navigate('settings'));
  }
  function bindDialogs() {
    $$('dialog').forEach(dialog => {
      $('.modal-close', dialog)?.addEventListener('click', () => dialog.close());
      dialog.addEventListener('click', event => { if (event.target === dialog && dialog.id !== 'login-dialog') dialog.close(); });
    });
  }
  function bindPwa() {
    const installButton = $('#install-app');
    $('#dismiss-feedback').addEventListener('click', hideFeedback);
    addEventListener('error', () => showFeedback('The app hit an unexpected error. Refresh the page and try again.'));
    addEventListener('unhandledrejection', () => showFeedback('An app request failed unexpectedly. Check your connection and try again.'));
    if ('serviceWorker' in navigator) navigator.serviceWorker.register('./sw.js', { scope: './' }).catch(error => showFeedback(`Offline installation could not start: ${error.message}. Check that /sw.js returns JavaScript, not a hosting security or error page.`, 'warning'));
    if (matchMedia('(display-mode: standalone)').matches || navigator.standalone === true) installButton.hidden = true;
    addEventListener('beforeinstallprompt', event => {
      event.preventDefault(); installPrompt = event; installButton.hidden = false;
    });
    addEventListener('appinstalled', () => { installPrompt = null; installButton.hidden = true; toast('forUs is on your home screen.'); });
    installButton.addEventListener('click', async () => {
      if (!installPrompt) return toast('Use your browser menu and choose “Install app” or “Add to Home Screen”.');
      installPrompt.prompt();
      const choice = await installPrompt.userChoice;
      if (choice.outcome === 'accepted') installButton.hidden = true;
      installPrompt = null;
    });
  }
  function navigate(name) {
    $$('.view').forEach(view => view.classList.toggle('active', view.id === `${name}-view`));
    $$('.nav-item').forEach(button => button.classList.toggle('active', button.dataset.nav === name));
    if (name === 'tasks') renderTasks(); if (name === 'insights') renderInsights();
    window.scrollTo({ top: 0, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
  }
  function bindProfile() {
    $('#login-form').addEventListener('submit', async event => {
      event.preventDefault();
      const button = $('button[type="submit"],button:not([type])', event.currentTarget); button.disabled = true;
      const profile = { name: $('#login-name').value.trim(), email: $('#login-email').value.trim().toLowerCase(), device: $('#login-device').value.trim() };
      try {
        const result = await api('auth.login', { ...profile, sharedQuestion: $('#login-question').value.trim(), sharedAnswer: $('#login-answer').value });
        if (result?.accessToken) localStorage.setItem('forus.accessToken', result.accessToken);
        if (result?.profile) Object.assign(profile, result.profile);
        state.profile = profile; state.couple = result?.couple || null; state.tasks = result?.tasks || []; state.sessions = result?.sessions || []; save();
        $('#login-dialog').close(); applyProfile(); render(); toast(offline() ? 'Your space is ready.' : 'Welcome back.');
      } catch (error) { toast(`Couldn’t connect: ${error.message}`); }
      finally { button.disabled = false; }
    });
    $('#save-profile').addEventListener('click', async () => {
      const name = $('#name-field').value.trim();
      if (!name) return toast('Add your name first.');
      try { await api('profile.save', { name }); state.profile = { ...state.profile, name }; save(); applyProfile(); toast('Details saved.'); }
      catch (e) { toast(`Couldn’t save: ${e.message}`); }
    });
  }
  function applyProfile() {
    const p = state.profile; if (!p) return;
    $('#profile-button').textContent = (p.name || 'A').trim().charAt(0).toUpperCase();
    $$('.mini-avatar:first-child').forEach(el => el.textContent = (p.name || 'A').trim().charAt(0).toUpperCase());
    $('#name-field').value = p.name || ''; $('#email-field').value = p.email || '';
    $('#sync-label').textContent = state.couple ? 'Together, wherever you are' : (offline() ? 'Just you, for now' : 'Connected');
  }
  function bindTasks() {
    $('#add-task-button').addEventListener('click', openTask); $('#add-task-page').addEventListener('click', openTask);
    $('#task-form').addEventListener('submit', async event => {
      if (event.submitter?.value !== 'save') return;
      event.preventDefault();
      const task = { id: crypto.randomUUID ? crypto.randomUUID() : String(Date.now()), title: $('#task-title').value.trim(), owner: $('#task-owner').value, dueDate: $('#task-due').value, done: false, createdAt: new Date().toISOString() };
      if (!task.title) return;
      try { const result = await api('tasks.add', { task }); if (result?.task) Object.assign(task, result.task); state.tasks.unshift(task); save(); $('#task-dialog').close(); event.currentTarget.reset(); render(); toast('Plan added.'); }
      catch (e) { toast(`Couldn’t add plan: ${e.message}`); }
    });
    $('#task-list').addEventListener('click', taskAction); $('#all-task-list').addEventListener('click', taskAction);
    $$('.filter').forEach(button => button.addEventListener('click', () => { filter = button.dataset.filter; $$('.filter').forEach(b => b.classList.toggle('active', b === button)); renderTasks(); }));
    $('#focus-task').addEventListener('change', () => {});
  }
  function openTask() { $('#task-due').value = ''; $('#task-dialog').showModal(); setTimeout(() => $('#task-title').focus(), 20); }
  async function taskAction(event) {
    const deleteButton = event.target.closest('[data-task-delete]');
    if (deleteButton) {
      const taskId = deleteButton.dataset.taskDelete;
      try { await api('tasks.delete', { taskId }); state.tasks = state.tasks.filter(item => item.id !== taskId); save(); render(); toast('Plan deleted.'); }
      catch (e) { toast(`Couldn’t delete plan: ${e.message}`); }
      return;
    }
    const button = event.target.closest('[data-task-toggle]'); if (!button) return;
    const task = state.tasks.find(item => item.id === button.dataset.taskToggle); if (!task) return;
    const done = !task.done;
    try { await api('tasks.update', { taskId: task.id, patch: { done } }); task.done = done; save(); render(); }
    catch (e) { toast(`Couldn’t update plan: ${e.message}`); }
  }
  function taskMarkup(task) {
    const due = task.dueDate ? new Date(`${task.dueDate}T12:00:00`).toLocaleDateString(undefined, { month: 'short', day: 'numeric' }) : task.owner || 'Us';
    return `<div class="task-row"><button class="task-check ${task.done ? 'checked' : ''}" data-task-toggle="${escapeHtml(task.id)}" aria-label="${task.done ? 'Mark incomplete' : 'Mark complete'}">${task.done ? '<i class="fa-solid fa-check"></i>' : ''}</button><span class="task-title ${task.done ? 'done' : ''}">${escapeHtml(task.title)}</span><span class="task-meta">${escapeHtml(due)}</span><button class="task-delete" data-task-delete="${escapeHtml(task.id)}" aria-label="Delete ${escapeHtml(task.title)}" title="Delete plan"><i class="fa-regular fa-trash-can"></i></button></div>`;
  }
  function renderTasks() {
    const recent = state.tasks.slice(0, 3);
    $('#task-list').innerHTML = recent.length ? recent.map(taskMarkup).join('') : '<div class="task-empty">No plans just yet. Add a little thing you’d like to do.</div>';
    const tasks = state.tasks.filter(t => filter === 'all' || (filter === 'done' ? t.done : !t.done));
    $('#all-task-list').innerHTML = tasks.length ? tasks.map(taskMarkup).join('') : '<div class="task-empty">Nothing here yet. Little by little is still progress.</div>';
    $('#focus-task').innerHTML = '<option value="">Just being here</option>' + state.tasks.filter(t => !t.done).map(t => `<option value="${escapeHtml(t.id)}">${escapeHtml(t.title)}</option>`).join('');
  }
  function render() { renderTasks(); renderInsights(); $('#couple-status').textContent = state.couple ? 'Connected' : 'Your space'; $('#invite-title').innerHTML = state.couple ? 'Better<br>together.' : 'Make this<br>space yours.'; $('#invite-copy').textContent = state.couple ? `Connected with ${state.couple.partnerName || 'your person'}.` : (state.couple?.code ? `Your code is ${state.couple.code}. Share it with your person.` : 'Share your couple code to connect your spaces.'); $('#my-code-wrap').hidden = !state.couple?.code; $('#my-code').textContent = state.couple?.code || '------'; $('#connection-heading').textContent = state.couple ? 'You found your person.' : 'A space for two.'; $('#connection-copy').textContent = state.couple ? `Your space is connected${state.couple.partnerName ? ` with ${state.couple.partnerName}` : ''}.` : 'Connect with your person using a six character code.'; applyProfile(); }

  function bindTimer() {
    $('#timer-toggle').addEventListener('click', async () => {
      if (timerId) { stopTimer(); return; }
      if (remaining === duration) {
        const selected = state.tasks.find(t => t.id === $('#focus-task').value);
        state.activeSession = { id: crypto.randomUUID ? crypto.randomUUID() : String(Date.now()), taskId: selected?.id || null, taskTitle: selected?.title || 'Just being here', note: $('#focus-note').value.trim(), startedAt: new Date().toISOString() };
        try { const result = await api('sessions.start', { session: state.activeSession }); if (result?.session) Object.assign(state.activeSession, result.session); }
        catch (e) { toast(`Couldn’t start session: ${e.message}`); state.activeSession = null; return; }
        save();
      }
      timerId = setInterval(() => { remaining--; updateTimer(); if (remaining <= 0) finishSession(); }, 1000); updateTimer();
      $('#timer-toggle').innerHTML = '<i class="fa-solid fa-pause"></i> Pause session'; $('#timer-state').textContent = 'YOU’RE HERE, TOGETHER'; $('#timer-caption').textContent = state.activeSession?.taskTitle || 'a little focus time';
    });
    $('#timer-reset').addEventListener('click', () => { if (timerId) stopTimer(); remaining = duration; state.activeSession = null; save(); updateTimer(); $('#timer-state').textContent = 'READY WHEN YOU ARE'; $('#timer-caption').textContent = 'a little focus time'; });
    $$('.duration').forEach(button => button.addEventListener('click', () => { if (timerId) return toast('Pause your session to change its length.'); $$('.duration').forEach(b => b.classList.toggle('active', b === button)); duration = Number(button.dataset.minutes) * 60; remaining = duration; updateTimer(); }));
  }
  function stopTimer() { clearInterval(timerId); timerId = null; $('#timer-toggle').innerHTML = '<i class="fa-solid fa-play"></i> Resume together'; $('#timer-state').textContent = 'PAUSED, STILL TOGETHER'; }
  async function finishSession() { clearInterval(timerId); timerId = null; const active = state.activeSession; if (active) { const session = { ...active, endedAt: new Date().toISOString(), durationSeconds: duration }; try { await api('sessions.stop', { sessionId: active.id, endedAt: session.endedAt }); } catch (e) { toast(`Session saved here; sync failed: ${e.message}`); } state.sessions.push(session); state.activeSession = null; save(); } remaining = duration; updateTimer(); $('#timer-toggle').innerHTML = '<i class="fa-solid fa-play"></i> Begin together'; $('#timer-state').textContent = 'A MOMENT WELL SPENT'; $('#timer-caption').textContent = 'you showed up'; renderInsights(); toast('Lovely work showing up for each other.'); }
  function updateTimer() { const mins = Math.floor(remaining / 60), secs = remaining % 60; $('#timer-clock').textContent = `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`; $('#timer-progress').style.strokeDashoffset = String(728.85 * (1 - remaining / duration)); document.title = timerId ? `${mins}:${String(secs).padStart(2, '0')} · forUs` : 'forUs — time, together'; }
  function renderInsights() {
    const weekAgo = Date.now() - 7 * 864e5;
    const sessions = state.sessions.filter(s => new Date(s.startedAt).getTime() >= weekAgo);
    const seconds = sessions.reduce((sum, s) => sum + (Number(s.durationSeconds) || 0), 0);
    const text = `${Math.floor(seconds / 3600)}h ${Math.floor(seconds % 3600 / 60)}m`;
    $('#week-hours').textContent = `${Math.floor(seconds / 3600)}:${String(Math.floor(seconds % 3600 / 60)).padStart(2, '0')}`;
    $('#insight-week').textContent = text; $('#insight-sessions').textContent = String(sessions.length); $('#insight-tasks').textContent = String(state.tasks.filter(t => t.done).length);
  }
  function bindConnect() {
    $('#connect-button').addEventListener('click', () => $('#connect-dialog').showModal()); $('#settings-connect').addEventListener('click', () => $('#connect-dialog').showModal());
    $('#create-space').addEventListener('click', async () => { try { const result = await api('couple.create'); state.couple = result?.couple || null; save(); render(); toast('Your couple code is ready to share.'); } catch (e) { toast(`Couldn’t create code: ${e.message}`); } });
    $('#copy-code').addEventListener('click', async () => { try { await navigator.clipboard.writeText(state.couple.code); toast('Code copied. Send it to your person.'); } catch { toast(`Your code is ${state.couple.code}`); } });
    $('#connect-form').addEventListener('submit', async event => { if (event.submitter?.value !== 'connect') return; event.preventDefault(); const code = $('#couple-code').value.trim().toUpperCase(); if (!/^[A-Z0-9]{6}$/.test(code)) return toast('Enter a six character code.'); try { const result = await api('couple.join', { code }); state.couple = result?.couple || { code, connected: true }; save(); $('#connect-dialog').close(); $('#couple-code').value = ''; render(); toast('Your spaces are connected.'); } catch (e) { toast(`Couldn’t connect: ${e.message}`); } });
  }
  function bindSettings() {
    $('#export-button').addEventListener('click', async () => { let data = { version: 1, exportedAt: new Date().toISOString(), ...state }; try { const result = await api('data.export'); if (result) data = { version: 1, exportedAt: new Date().toISOString(), ...result }; } catch (e) { toast(`Using local copy: ${e.message}`); } const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }); const link = document.createElement('a'); link.href = URL.createObjectURL(blob); link.download = `forus-${new Date().toISOString().slice(0, 10)}.json`; link.click(); URL.revokeObjectURL(link.href); });
    $('#import-file').addEventListener('change', async event => { const file = event.target.files?.[0]; if (!file) return; try { const imported = JSON.parse(await file.text()); if (!Array.isArray(imported.tasks) || !Array.isArray(imported.sessions)) throw new Error('This file does not look like a forUs export.'); await api('data.import', { data: imported }); state = { ...state, ...imported }; save(); render(); toast('Your data is back.'); } catch (e) { toast(`Couldn’t import: ${e.message}`); } finally { event.target.value = ''; } });
    $('#reset-data').addEventListener('click', async () => { if (!confirm('Delete the plans you created and your focus history from forUs? Your account and couple connection will remain. This cannot be undone.')) return; try { await api('data.reset'); localStorage.removeItem(KEY); localStorage.removeItem('forus.accessToken'); state = { ...initial }; openLogin(); toast('Your data was reset.'); } catch (e) { toast(`Couldn’t reset: ${e.message}`); } });
  }
  function initScene() {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    import('https://cdn.jsdelivr.net/npm/three@0.166.1/build/three.module.js').then(THREE => {
      const canvas = $('#scene'), renderer = new THREE.WebGLRenderer({ canvas, alpha: true, antialias: true }); renderer.setPixelRatio(Math.min(devicePixelRatio, 1.5)); renderer.setSize(innerWidth, innerHeight); renderer.setClearColor(0x000000, 0);
      const scene = new THREE.Scene(), camera = new THREE.PerspectiveCamera(42, innerWidth / innerHeight, .1, 100); camera.position.z = 9;
      const geometry = new THREE.IcosahedronGeometry(1.2, 2), material = new THREE.MeshPhysicalMaterial({ color: 0x9d315b, roughness: .24, metalness: .28, transmission: .22, thickness: .8, transparent: true, opacity: .5, wireframe: false });
      const orb = new THREE.Mesh(geometry, material); orb.position.set(4.3, 1.8, -2.5); orb.scale.set(1.15, 1.15, 1.15); scene.add(orb);
      const wire = new THREE.Mesh(new THREE.IcosahedronGeometry(1.25, 1), new THREE.MeshBasicMaterial({ color: 0xf86695, wireframe: true, transparent: true, opacity: .18 })); orb.add(wire);
      const fill = new THREE.PointLight(0x9f2d61, 15, 20); fill.position.set(-2, 2, 4); scene.add(fill); const light = new THREE.PointLight(0xff789e, 18, 20); light.position.set(2, 4, 3); scene.add(light); scene.add(new THREE.AmbientLight(0x53273c, 2));
      let mx = 0, my = 0; addEventListener('pointermove', e => { mx = (e.clientX / innerWidth - .5) * .3; my = (e.clientY / innerHeight - .5) * .2; }, { passive: true });
      const resize = () => { camera.aspect = innerWidth / innerHeight; camera.updateProjectionMatrix(); renderer.setSize(innerWidth, innerHeight); }; addEventListener('resize', resize, { passive: true });
      const animate = () => { if (!document.hidden) { orb.rotation.y += .002; orb.rotation.x += .001; orb.position.x = 4.1 + mx; orb.position.y = 1.6 - my; renderer.render(scene, camera); } requestAnimationFrame(animate); }; animate();
    }).catch(() => { /* CSS atmosphere and 3D heart remain as a graceful fallback. */ });
  }
  setup();
})();
