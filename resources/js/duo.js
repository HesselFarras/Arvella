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
  pendingCandidates: [],
};

const api = (url, options = {}) =>
  fetch(url, {
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...options.headers,
    },
    ...options,
  }).then(async (response) => {
    const type = response.headers.get('content-type') || '';
    const data = type.includes('application/json') ? await response.json() : {};
    if (!response.ok) {
      throw new Error(data.message || `Request gagal (${response.status})`);
    }
    return data;
  });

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
  state.token = token;
  state.role = 'guest';
  state.name = name || 'Guest';
  state.guestKey ||=
    sessionStorage.getItem(`arvella_duo_guest_key_${token}`) || crypto.randomUUID();
  sessionStorage.setItem(`arvella_duo_guest_key_${token}`, state.guestKey);
  return token;
}

export function duoSupport() {
  return Boolean(window.RTCPeerConnection && navigator.mediaDevices?.getUserMedia);
}

function attachDataChannelListeners(channel) {
  channel.onmessage = (event) => {
    window.dispatchEvent(new CustomEvent('duo-photo', { detail: event.data }));
  };
}

export async function connectDuo(token, role, name, onRemote, onLocal) {
  state.hostKey =
    state.hostKey ||
    (role === 'host'
      ? sessionStorage.getItem(`arvella_duo_host_key_${token}`) ||
        sessionStorage.getItem('arvella_duo_host_key')
      : null);

  if (state.peer) state.peer.close();
  state.stream?.getTracks().forEach((track) => track.stop());

  state.processedSignals.clear();
  state.pendingCandidates = [];
  state.token = token;
  state.role = role;
  state.name = name || state.name || 'Guest';
  state.guestKey ||=
    sessionStorage.getItem(`arvella_duo_guest_key_${token}`) || crypto.randomUUID();
  sessionStorage.setItem(`arvella_duo_guest_key_${token}`, state.guestKey);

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

  peer.onicecandidate = (event) => {
    if (event.candidate) {
      send({ type: 'candidate', candidate: event.candidate }).catch((err) => {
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
    await send({ type: 'offer', description: peer.localDescription });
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

  console.log('[DUO] pollDuo started - role:', currentRole, 'token:', token);

  const room = await api(`/api/duo/${token}/state`);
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

    if (
      signal.type === 'offer' &&
      currentRole === 'guest' &&
      state.peer.remoteDescription === null
    ) {
      await state.peer.setRemoteDescription(signal.description);
      const answer = await state.peer.createAnswer();
      await state.peer.setLocalDescription(answer);

      await api(`/api/duo/${token}/signal`, {
        method: 'POST',
        body: JSON.stringify({
          role: currentRole,
          name: state.name,
          signal: {
            type: 'answer',
            description: JSON.parse(JSON.stringify(state.peer.localDescription)),
          },
          host_key: state.hostKey,
          guest_key: state.guestKey,
        }),
      });
    } else if (
      signal.type === 'answer' &&
      currentRole === 'host' &&
      state.peer.remoteDescription === null
    ) {
      await state.peer.setRemoteDescription(signal.description);
    } else if (signal.type === 'candidate' && signal.candidate) {
      if (state.peer.remoteDescription) {
        await state.peer.addIceCandidate(signal.candidate);
      } else {
        state.pendingCandidates.push(signal.candidate);
      }
    }

    if (state.peer.remoteDescription && state.pendingCandidates.length) {
      for (const candidate of state.pendingCandidates.splice(0)) {
        await state.peer.addIceCandidate(candidate);
      }
    }

    state.processedSignals.add(signalId);
  }

  return room;
}

export function disconnectDuo() {
  state.peer?.close();
  state.stream?.getTracks().forEach((track) => track.stop());
  state.peer = null;
  state.stream = null;
  state.channel = null;
  state.pendingCandidates = [];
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
  const payload = JSON.stringify({ type: 'photo', round, data: dataUrl });
  if (payload.length > 1000000) {
    throw new Error('Foto Duo terlalu besar.');
  }
  state.channel.send(payload);
}

window.ArvellaDuo = {
  createDuoRoom,
  joinDuoRoom,
  duoSupport,
  connectDuo,
  disconnectDuo,
  pollDuo,
  sendDuoPhoto,
  getHostKey: () => state.hostKey,
  getGuestKey: () => state.guestKey,
};