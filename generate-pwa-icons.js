const fs = require('fs');
const zlib = require('zlib');
function crc32(buf) {
  let crc = ~0;
  for (let i = 0; i < buf.length; i++) {
    crc = (crc >>> 8) ^ table[(crc ^ buf[i]) & 0xff];
  }
  return ~crc >>> 0;
}
const table = new Uint32Array(256);
for (let n = 0; n < 256; n++) {
  let c = n;
  for (let k = 0; k < 8; k++) {
    c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
  }
  table[n] = c >>> 0;
}
function chunk(type, data) {
  const typeBuf = Buffer.from(type, 'ascii');
  const len = Buffer.alloc(4);
  len.writeUInt32BE(data.length, 0);
  const crc = Buffer.alloc(4);
  crc.writeUInt32BE(crc32(Buffer.concat([typeBuf, data])), 0);
  return Buffer.concat([len, typeBuf, data, crc]);
}
function createPNG(path, size, rgb) {
  const pixels = Buffer.alloc(size * size * 4);
  for (let i = 0; i < size * size; i++) {
    pixels[i * 4] = rgb[0];
    pixels[i * 4 + 1] = rgb[1];
    pixels[i * 4 + 2] = rgb[2];
    pixels[i * 4 + 3] = 255;
  }
  const rows = [];
  for (let y = 0; y < size; y++) {
    rows.push(Buffer.concat([Buffer.from([0]), pixels.subarray(y * size * 4, (y + 1) * size * 4)]));
  }
  const idat = zlib.deflateSync(Buffer.concat(rows));
  const chunks = [
    Buffer.from('\x89PNG\r\n\x1a\n', 'binary'),
    chunk('IHDR', (() => { const b = Buffer.alloc(13); b.writeUInt32BE(size, 0); b.writeUInt32BE(size, 4); b.writeUInt8(8, 8); b.writeUInt8(6, 9); b.writeUInt8(0, 10); b.writeUInt8(0, 11); b.writeUInt8(0, 12); return b; })()),
    chunk('IDAT', idat),
    chunk('IEND', Buffer.alloc(0)),
  ];
  fs.writeFileSync(path, Buffer.concat(chunks));
}
createPNG('assets/icon-192.png', 192, [13, 71, 255]);
createPNG('assets/icon-512.png', 512, [13, 71, 255]);
console.log('icon-192.png and icon-512.png created');
