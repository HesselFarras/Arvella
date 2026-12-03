const chunk = (bytes, size = 180) => Array.from({ length: Math.ceil(bytes.length / size) }, (_, index) => bytes.slice(index * size, (index + 1) * size));

export async function printEscPos(bytes) {
    if (!navigator.bluetooth) throw new Error('Web Bluetooth tidak didukung browser ini.');
    const device = await navigator.bluetooth.requestDevice({ acceptAllDevices: true, optionalServices: [0x18f0, 0xff00, 0xffe0] });
    const server = await device.gatt.connect();
    let characteristic;
    for (const service of await server.getPrimaryServices()) {
        for (const candidate of await service.getCharacteristics()) {
            if (candidate.properties.write || candidate.properties.writeWithoutResponse) { characteristic = candidate; break; }
        }
        if (characteristic) break;
    }
    if (!characteristic) throw new Error('Characteristic printer tidak ditemukan.');
    for (const part of chunk(bytes)) await characteristic.writeValue(new Uint8Array(part));
    return device.name || 'Bluetooth printer';
}

window.ArvellaBluetooth = { printEscPos };
