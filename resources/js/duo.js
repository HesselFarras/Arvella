const state = {
  peer: null,
  role: null,
  name: 'Guest',
  token: null,
  hostKey: null,
  guestKey: null,
  stream: null,
  channel: null,
  processedSignals: new Set(),
  seenShoots: new Set(),
  pendingCandidates: [],
  answerSent: false,
  isPolling: false,
  candidateQueue: Promise.resolve(),
  photoChunks: new Map(),
};

const MAX_PHOTO_CHUNK_LENGTH = 12000;

function dispatchPhotoChunk(chunk) {
  if (!chunk || typeof chunk.id !== 'string' || !Number.isInteger(chunk.index) || !Number.isInteger(chunk.total) || chunk.index < 0 || chunk.index >= chunk.total || chunk.total < 1 || chunk.total > 256 || typeof chunk.data !== 'string') return;
  let transfer = state.photoChunks.get(chunk.id);
  if (!transfer) {
    if (state.photoChunks.size >= 8) state.photoChunks.delete(state.photoChunks.keys().next().value);
    transfer = { total: chunk.total, chunks: new Array(chunk.total), received: 0 };
    state.photoChunks.set(chunk.id, transfer);
  }
  if (transfer.total !== chunk.total || transfer.chunks[chunk.index] !== undefined) return;
  transfer.chunks[chunk.index] = chunk.data;
  transfer.received += 1;
  if (transfer.received !== transfer.total) return;
  state.photoChunks.delete(chunk.id);
  window.dispatchEvent(new CustomEvent('duo-photo', { detail: transfer.chunks.join('') }));
}

const api = (url, options = {}) => {
  const controller = new AbortController();
  const timeout = setTimeout(() => controller.abort(), 12000);
  return fetch(url, {
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...options.headers,
    },
    signal: controller.signal,
    ...options,
  }).then(async (response) => {
    const type = response.headers.get('content-type') || '';
    const data = type.includes('application/json') ? await response.json() : {};
    if (!response.ok) {
      throw new Error(data.message || `Request gagal (${response.status})`);
    }
    return data;
  }).catch((error) => {
    if (error.name === 'AbortError') throw new Error('Server tidak merespons. Coba lagi.');
    if (error instanceof TypeError) throw new Error('Koneksi gagal. Cek jaringan, lalu coba lagi.');
    throw error;
  }).finally(() => clearTimeout(timeout));
};

function normalizeSdp(description) {
  if (!description || typeof description.sdp !== 'string') {
    return description;
  }

  const lines = description.sdp
    .replace(/\r\n/g, '\n')
    .replace(/\r/g, '\n')
    .split('\n')
    .map((line) => line.trim())
    .filter((line) => /^[a-zA-Z]=.+$/.test(line));

  return {
    type: description.type,
    sdp: lines.length ? `${lines.join('\r\n')}\r\n` : description.sdp,
  };
}

function dispatchShoot(payload) {
  const startAt = Number(payload?.startAt);
  if (payload?.type !== 'shoot-start' || !Number.isFinite(startAt)) return;
  const key = String(Math.round(startAt));
  if (state.seenShoots.has(key)) return;
  state.seenShoots.add(key);
  window.dispatchEvent(new CustomEvent('duo-shoot', { detail: { ...payload, startAt } }));
}

function handleChannelMessage(rawData) {
  let dataToSend = rawData;
  try {
    const parsed = typeof rawData === 'string' ? JSON.parse(rawData) : rawData;
    if (parsed) {
      dataToSend = parsed;
    }
    if (parsed && parsed.type === 'shoot-start') {
      dispatchShoot(parsed);
      return;
    }
    if (parsed && parsed.type === 'photo-chunk') {
      dispatchPhotoChunk(parsed);
      return;
    }
  } catch {
    // Bukan JSON kontrol, teruskan sebagai event foto
  }

  window.dispatchEvent(new CustomEvent('duo-photo', { detail: dataToSend }));
}

export async function createDuoRoom(name = 'Guest', roomCode = '') {
  const room = await api('/api/duo/rooms', {
    method: 'POST',
    body: JSON.stringify({ name, room_code: roomCode }),
  });

  state.hostKey = room.host_key;
  if (room.token && room.host_key) {
    sessionStorage.setItem(`arvella_duo_host_key_${room.token}`, room.host_key);
  }
  return room;
}

export function joinDuoRoom(token, name = 'Guest') {
  if (!token) throw new Error('Tautan ruang tidak valid.');
  state.token = token;
  state.role = 'guest';
  state.name = name || 'Guest';
  state.guestKey =
    sessionStorage.getItem(`arvella_duo_guest_key_${token}`) || crypto.randomUUID();
  sessionStorage.setItem(`arvella_duo_guest_key_${token}`, state.guestKey);
  return token;
}

export function duoSupport() {
  return Boolean(window.RTCPeerConnection && navigator.mediaDevices?.getUserMedia);
}

function attachDataChannelListeners(channel) {
  channel.onmessage = (event) => {
    handleChannelMessage(event.data);
  };
}

export async function connectDuo(token, role, name, onRemote, onLocal) {
  if (!token || !['host', 'guest'].includes(role)) {
    throw new Error('Ruang atau peran Duo belum siap.');
  }
  if (state.peer) state.peer.close();
  state.stream?.getTracks().forEach((track) => track.stop());

  state.processedSignals.clear();
  state.pendingCandidates = [];
  state.photoChunks.clear();
  state.answerSent = false;
  state.isPolling = false;
  state.token = token;
  state.role = role;
  state.name = name || state.name || 'Guest';

  if (role === 'host') {
    state.hostKey =
      state.hostKey ||
      sessionStorage.getItem(`arvella_duo_host_key_${token}`) ||
      sessionStorage.getItem('arvella_duo_host_key');
    state.guestKey = null;
  } else {
    state.hostKey = null;
    state.guestKey =
      sessionStorage.getItem(`arvella_duo_guest_key_${token}`) || crypto.randomUUID();
    sessionStorage.setItem(`arvella_duo_guest_key_${token}`, state.guestKey);
  }

  console.log('[DUO] connectDuo initiated - token:', token, 'role:', role);

  const turnUrl = window.ARVELLA_TURN_URL;
  const iceServers = turnUrl
    ? [
        {
          urls: turnUrl,
          username: window.ARVELLA_TURN_USERNAME,
          credential: window.ARVELLA_TURN_CREDENTIAL,
        },
      ]
    : [{ urls: 'stun:stun.l.google.com:19302' }];

  console.log(
    '[DUO] ICE servers configured -' +
      (turnUrl ? ' TURN enabled' : ' STUN only (stun:stun.l.google.com:19302)')
  );

  const peer = new RTCPeerConnection({ iceServers });
  state.peer = peer;

  peer.ontrack = (event) => {
    if (event.streams[0]) onRemote?.(event.streams[0]);
  };

  if (role === 'host') {
    state.channel = peer.createDataChannel('photos');
    attachDataChannelListeners(state.channel);
  } else {
    state.channel = null;
  }

  peer.ondatachannel = (event) => {
    state.channel = event.channel;
    attachDataChannelListeners(state.channel);
  };

  try {
    state.stream = await navigator.mediaDevices.getUserMedia({
      video: true,
      audio: false,
    });
    console.log('[DUO] getUserMedia success, tracks:', state.stream.getTracks().length);
  } catch (error) {
    const messages = {
      NotAllowedError: 'Izin kamera ditolak. Izinkan kamera lalu coba lagi.',
      NotReadableError: 'Kamera sedang dipakai aplikasi atau browser lain.',
      OverconstrainedError: 'Kamera tidak mendukung pengaturan ini.',
      SecurityError: 'Kamera butuh HTTPS atau localhost.',
    };
    throw new Error(messages[error.name] || 'Kamera tidak tersedia.');
  }

  onLocal?.(state.stream);
  state.stream.getTracks().forEach((track) => peer.addTrack(track, state.stream));

  const send = (signal) => {
    const currentRole = state.role || role;
    if (!token || !['host', 'guest'].includes(currentRole)) {
      return Promise.reject(new Error('Role Duo belum siap.'));
    }

    const payload = {
      role: currentRole,
      name: state.name,
      signal: JSON.parse(JSON.stringify(signal)),
      host_key: state.hostKey,
      guest_key: state.guestKey,
    };

    return api(`/api/duo/${token}/signal`, {
      method: 'POST',
      body: JSON.stringify(payload),
    });
  };

  state.candidateQueue = Promise.resolve();
  peer.onicecandidate = (event) => {
    if (event.candidate) {
      state.candidateQueue = state.candidateQueue
        .then(() => send({ type: 'candidate', candidate: event.candidate }))
        .catch((err) => {
          console.warn('[DUO] gagal kirim ICE candidate:', err.message);
        });
    }
  };

  peer.onconnectionstatechange = () => {
    console.log('[DUO] connectionState changed to:', peer.connectionState);
    if (['failed', 'disconnected'].includes(peer.connectionState)) {
      window.dispatchEvent(
        new CustomEvent('duo-connection-error', { detail: peer.connectionState })
      );
    }
    if (peer.connectionState === 'connected') {
      window.dispatchEvent(new CustomEvent('duo-connection-ready'));
    }
  };

  peer.oniceconnectionstatechange = () => {
    console.log('[DUO] iceConnectionState changed to:', peer.iceConnectionState);
    if (['failed', 'disconnected'].includes(peer.iceConnectionState)) {
      window.dispatchEvent(
        new CustomEvent('duo-connection-error', {
          detail: peer.iceConnectionState,
        })
      );
    }
  };

  if (role === 'host') {
    const offer = await peer.createOffer();
    await peer.setLocalDescription(offer);
    console.log('[DUO] sending offer...');
    await send({ type: 'offer', description: offer });
    console.log('[DUO] offer sent successfully');
  }

  return state.stream;
}

export async function pollDuo(token, role = state.role) {
  const currentRole = state.role || role;
  if (state.peer?.connectionState === 'closed') {
    throw new Error('Koneksi Duo sudah ditutup.');
  }
  if (!token || !['host', 'guest'].includes(currentRole)) {
    throw new Error('Room Duo belum siap.');
  }
  if (state.isPolling) return null;

  state.isPolling = true;
  try {
    const room = await api(`/api/duo/${token}/state`).catch((error) => {
      console.warn('[DUO] poll gagal, coba lagi:', error.message);
      return null;
    });
    if (!room) return null;
    const signals =
      currentRole === 'host' ? room.guest_signals || [] : room.host_signals || [];

    if (!state.peer) return room;

    for (const [index, signal] of signals.entries()) {
      const signalId = signal.id || `${currentRole}:${index}:${signal.type}`;
      if (state.processedSignals.has(signalId)) continue;

      console.log(
        '[DUO] processing signal #' + (index + 1) + ' - type:',
        signal.type,
        'signalId:',
        signalId
      );

      try {
        if (signal.type === 'offer' && currentRole === 'guest') {
          if (state.peer.remoteDescription === null) {
            await state.peer.setRemoteDescription(
              new RTCSessionDescription(normalizeSdp(signal.description))
            );
          }

          if (!state.answerSent) {
            const answer = await state.peer.createAnswer();
            await state.peer.setLocalDescription(answer);
            console.log('[DUO] sending answer...');

            await api(`/api/duo/${token}/signal`, {
              method: 'POST',
              body: JSON.stringify({
                role: currentRole,
                name: state.name,
                signal: {
                  type: 'answer',
                  description: {
                    type: answer.type,
                    sdp: answer.sdp,
                  },
                },
                host_key: state.hostKey,
                guest_key: state.guestKey,
              }),
            });

            state.answerSent = true;
            console.log('[DUO] answer sent successfully');
          }
        } else if (
          signal.type === 'answer' &&
          currentRole === 'host' &&
          state.peer.remoteDescription === null
        ) {
          await state.peer.setRemoteDescription(
            new RTCSessionDescription(normalizeSdp(signal.description))
          );
          console.log('[DUO] host setRemoteDescription(answer) success');
        } else if (signal.type === 'candidate' && signal.candidate) {
          const iceCandidate = new RTCIceCandidate(signal.candidate);
          if (state.peer.remoteDescription) {
            await state.peer.addIceCandidate(iceCandidate);
          } else {
            state.pendingCandidates.push(iceCandidate);
          }
        } else if (signal.type === 'shoot-start') {
          dispatchShoot(signal);
        } else if (signal.type === 'photo') {
          window.dispatchEvent(new CustomEvent('duo-photo', { detail: signal }));
        } else if (signal.type === 'photo-chunk') {
          dispatchPhotoChunk(signal);
        }

        if (state.peer.remoteDescription && state.pendingCandidates.length) {
          for (const candidate of state.pendingCandidates.splice(0)) {
            await state.peer.addIceCandidate(candidate);
          }
        }

        state.processedSignals.add(signalId);
      } catch (err) {
        console.error(`[DUO] error processing signal (${signal.type}):`, err);
      }
    }

    return room;
  } finally {
    state.isPolling = false;
  }
}

export async function triggerDuoShoot(options = {}) {
  if (state.role !== 'host') {
    throw new Error('Hanya host yang dapat memulai sesi foto.');
  }
  const startInMs = Number.isFinite(options.startInMs) ? options.startInMs : 800;
  const rounds = Number.isInteger(options.rounds) ? options.rounds : 4;
  const payload = {
    type: 'shoot-start',
    startAt: Date.now() + Math.max(0, startInMs),
    rounds,
    by: state.role || 'host',
  };

  dispatchShoot(payload);

  if (state.channel && state.channel.readyState === 'open') {
    try {
      state.channel.send(JSON.stringify(payload));
    } catch (error) {
      console.warn('[DUO] data channel shoot-start gagal:', error.message);
    }
  }

  if (!state.token || !['host', 'guest'].includes(state.role)) {
    throw new Error('Room Duo belum siap.');
  }

  await api(`/api/duo/${state.token}/signal`, {
    method: 'POST',
    body: JSON.stringify({
      role: state.role,
      name: state.name,
      signal: payload,
      host_key: state.hostKey,
      guest_key: state.guestKey,
    }),
  });
}

export function disconnectDuo() {
  state.peer?.close();
  state.stream?.getTracks().forEach((track) => track.stop());
  state.peer = null;
  state.stream = null;
  state.channel = null;
  state.pendingCandidates = [];
  state.photoChunks.clear();
  state.answerSent = false;
  state.isPolling = false;
}

export async function sendDuoPhoto(dataUrl, round = 0) {
  if (!dataUrl || !Number.isInteger(round) || round < 0 || round > 3) {
    throw new Error('Foto Duo tidak valid.');
  }
  if (!state.channel) {
    throw new Error('Koneksi duo belum siap.');
  }

  if (state.channel.readyState !== 'open') {
    await new Promise((resolve, reject) => {
      const timeout = setTimeout(
        () => reject(new Error('Koneksi duo belum siap.')),
        10000
      );
      state.channel.addEventListener(
        'open',
        () => {
          clearTimeout(timeout);
          resolve();
        },
        { once: true }
      );
    });
  }

  console.log('[DUO] sending photo - round:', round);
  const photo = JSON.stringify({ type: 'photo', round, data: dataUrl });
  if (photo.length > 2000000) {
    throw new Error('Foto Duo terlalu besar.');
  }
  if (photo.length <= MAX_PHOTO_CHUNK_LENGTH) {
    state.channel.send(photo);
    return;
  }

  const id = `${Date.now()}-${round}-${Math.random().toString(36).slice(2)}`;
  const total = Math.ceil(photo.length / MAX_PHOTO_CHUNK_LENGTH);
  for (let index = 0; index < total; index += 1) {
    const payload = JSON.stringify({
      type: 'photo-chunk',
      id,
      index,
      total,
      data: photo.slice(index * MAX_PHOTO_CHUNK_LENGTH, (index + 1) * MAX_PHOTO_CHUNK_LENGTH),
    });
    while (state.channel.readyState === 'open' && state.channel.bufferedAmount > MAX_PHOTO_CHUNK_LENGTH * 4) {
      await new Promise((resolve) => setTimeout(resolve, 25));
    }
    if (state.channel.readyState !== 'open') throw new Error('Koneksi duo terputus saat mengirim foto.');
    state.channel.send(payload);
  }
}

window.ArvellaDuo = {
  createDuoRoom,
  joinDuoRoom,
  duoSupport,
  connectDuo,
  disconnectDuo,
  pollDuo,
  triggerDuoShoot,
  sendDuoPhoto,
  getHostKey: () => state.hostKey,
  getGuestKey: () => state.guestKey,
};