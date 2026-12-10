export function grayscale(imageData) {
    const pixels = imageData.data;
    for (let i = 0; i < pixels.length; i += 4) {
        const value = Math.round(.299 * pixels[i] + .587 * pixels[i + 1] + .114 * pixels[i + 2]);
        pixels[i] = pixels[i + 1] = pixels[i + 2] = value;
    }
    return imageData;
}

export function dither(imageData) {
    const { data, width, height } = imageData;
    const value = (x, y) => data[(y * width + x) * 4];
    const set = (x, y, next) => { const i = (y * width + x) * 4; data[i] = data[i + 1] = data[i + 2] = next; };
    for (let y = 0; y < height; y++) for (let x = 0; x < width; x++) {
        const old = value(x, y); const next = old < 128 ? 0 : 255; const error = old - next; set(x, y, next);
        [[1, 0, 7], [-1, 1, 3], [0, 1, 5], [1, 1, 1]].forEach(([dx, dy, weight]) => { const nx = x + dx, ny = y + dy; if (nx >= 0 && nx < width && ny < height) set(nx, ny, Math.max(0, Math.min(255, value(nx, ny) + error * weight / 16))); });
    }
    return imageData;
}

export function escPosRaster(imageData) {
    const widthBytes = Math.ceil(imageData.width / 8); const bytes = [0x1d, 0x76, 0x30, 0x00, widthBytes & 255, widthBytes >> 8, imageData.height & 255, imageData.height >> 8];
    for (let y = 0; y < imageData.height; y++) for (let x = 0; x < widthBytes * 8; x += 8) { let byte = 0; for (let bit = 0; bit < 8; bit++) if (x + bit < imageData.width && imageData.data[(y * imageData.width + x + bit) * 4] < 128) byte |= 128 >> bit; bytes.push(byte); }
    return new Uint8Array(bytes);
}

if (typeof window !== 'undefined') window.ArvellaThermal = { grayscale, dither, escPosRaster };
