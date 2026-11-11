#!/usr/bin/env node
// Convert the configured Crystal Server OTBM world and appearances.dat to OTClient OTMM v1.
// Run from the repository root: node tibiaserver/tools/generate_minimap_otmm.js
const fs = require('node:fs');
const path = require('node:path');
const zlib = require('node:zlib');

const root = path.resolve(__dirname, '../..');
const mapPath = path.join(root, 'tibiaserver/data-global/world/world.otbm');
const appearancesPath = path.join(root, 'tibiaserver/data/items/appearances.dat');
const outputPath = path.join(root, 'CrystalOTC/data/minimap.otmm');
const BLOCK = 64;
const TILE_BYTES = 3; // flags, color, ground speed

function readVarint(buf, state) {
  let value = 0;
  let shift = 0;
  while (state.i < buf.length && shift < 70) {
    const b = buf[state.i++];
    value += (b & 0x7f) * 2 ** shift;
    if (!(b & 0x80)) return value;
    shift += 7;
  }
  throw new Error('Invalid protobuf varint');
}

function protobufFields(buf) {
  const state = { i: 0 };
  const fields = [];
  while (state.i < buf.length) {
    const tag = readVarint(buf, state);
    const number = Math.floor(tag / 8);
    const wire = tag & 7;
    if (wire === 0) fields.push([number, wire, readVarint(buf, state)]);
    else if (wire === 1) {
      if (state.i + 8 > buf.length) throw new Error('Truncated protobuf fixed64');
      fields.push([number, wire, buf.subarray(state.i, state.i + 8)]);
      state.i += 8;
    } else if (wire === 2) {
      const len = readVarint(buf, state);
      if (state.i + len > buf.length) throw new Error('Truncated protobuf message');
      fields.push([number, wire, buf.subarray(state.i, state.i + len)]);
      state.i += len;
    } else if (wire === 5) {
      if (state.i + 4 > buf.length) throw new Error('Truncated protobuf fixed32');
      fields.push([number, wire, buf.subarray(state.i, state.i + 4)]);
      state.i += 4;
    } else throw new Error(`Unsupported protobuf wire type ${wire}`);
  }
  return fields;
}

function appearanceColors(buf) {
  const colors = new Map();
  for (const [field, wire, object] of protobufFields(buf)) {
    if (field !== 1 || wire !== 2) continue; // Appearances.object
    let id;
    let flags;
    for (const [n, w, value] of protobufFields(object)) {
      if (n === 1 && w === 0) id = value;
      if (n === 3 && w === 2) flags = value;
    }
    if (id === undefined || !flags) continue;
    let unpass = false;
    let color;
    for (const [n, w, flag] of protobufFields(flags)) {
      if (n === 13 && w === 0 && flag !== 0) unpass = true; // AppearanceFlags.unpass
      if (n !== 30 || w !== 2) continue; // AppearanceFlags.automap
      for (const [automapField, automapWire, value] of protobufFields(flag)) {
        if (automapField === 1 && automapWire === 0 && value > 0 && value < 255) {
          color = value;
        }
      }
    }
    if (color !== undefined || unpass) colors.set(id, { color, unpass });
  }
  return colors;
}

class OTBMReader {
  constructor(data, onTile) {
    this.data = data;
    this.i = 4; // four-byte OTBM identifier
    this.onTile = onTile;
    this.area = null;
  }
  node() {
    if (this.data[this.i++] !== 0xfe) throw new Error(`Expected OTBM node at ${this.i - 1}`);
    const type = this.data[this.i++];
    const payload = [];
    const itemIds = [];
    while (this.i < this.data.length) {
      const b = this.data[this.i++];
      if (b === 0xfd) {
        if (this.i >= this.data.length) throw new Error('Truncated OTBM escape');
        payload.push(this.data[this.i++]);
      } else if (b === 0xfe) {
        this.i--;
        if (type === 4 && payload.length >= 5) {
          const header = Buffer.from(payload);
          this.area = { x: header.readUInt16LE(0), y: header.readUInt16LE(2), z: header[4] };
        }
        const child = this.node();
        if ((type === 5 || type === 14) && child.type === 6 && child.itemId !== undefined) itemIds.push(child.itemId);
        if (type === 4 && child.tile) this.onTile(child.tile, this.area);
        if (type === 6 && child.type === 6) { /* nested item properties are not relevant */ }
      } else if (b === 0xff) {
        break;
      } else payload.push(b);
    }
    const raw = Buffer.from(payload);
    if (type === 4) {
      if (raw.length < 5) throw new Error('Invalid OTBM tile area');
      this.area = { x: raw.readUInt16LE(0), y: raw.readUInt16LE(2), z: raw[4] };
    }
    if (type === 6) {
      return { type, itemId: raw.length >= 2 ? raw.readUInt16LE(0) : undefined };
    }
    if (type === 5 || type === 14) {
      const offset = type === 14 ? 6 : 2; // coords, plus house id for house tiles
      if (raw.length < offset) throw new Error('Invalid OTBM tile');
      let groundId;
      for (let p = offset; p < raw.length;) {
        const attr = raw[p++];
        if (attr === 3) p += 4; // tile flags
        else if (attr === 9 && p + 2 <= raw.length) {
          groundId = raw.readUInt16LE(p);
          p += 2;
        } else break;
      }
      const tile = { x: raw[0], y: raw[1], groundId, itemIds };
      return { type, tile };
    }
    return { type, payload: raw };
  }
  parse() {
    if (this.data.subarray(0, 4).toString('ascii') !== 'OTBM' && !this.data.subarray(0, 4).equals(Buffer.alloc(4))) {
      throw new Error('Unrecognized OTBM header');
    }
    this.node();
  }
}

function generate() {
  let mapData = fs.readFileSync(mapPath);
  if (mapData[0] === 0x1f && mapData[1] === 0x8b) mapData = zlib.gunzipSync(mapData);
  const colors = appearanceColors(fs.readFileSync(appearancesPath));
  if (!colors.size) throw new Error('No automap colors found in appearances.dat');

  const blocks = new Map();
  let tiles = 0;
  let colored = 0;
  let matchedIds = 0;
  const getBlock = (x, y, z) => {
    const bx = Math.floor(x / BLOCK);
    const by = Math.floor(y / BLOCK);
    const key = `${z}:${bx}:${by}`;
    let block = blocks.get(key);
    if (!block) {
      block = Buffer.alloc(BLOCK * BLOCK * TILE_BYTES);
      for (let i = 0; i < BLOCK * BLOCK; i++) {
        block[i * TILE_BYTES] = 0;
        block[i * TILE_BYTES + 1] = 255;
        block[i * TILE_BYTES + 2] = 10;
      }
      blocks.set(key, block);
    }
    return { block, bx, by };
  };

  const reader = new OTBMReader(mapData, (tile, area) => {
    if (!area) throw new Error('Tile found outside tile area');
    const x = area.x + tile.x;
    const y = area.y + tile.y;
    const z = area.z;
    if (x > 0xffff || y > 0xffff || z > 15) return;
    const candidates = tile.itemIds.slice().reverse();
    if (tile.groundId !== undefined) candidates.push(tile.groundId);
    let color = 255;
    let notWalkable = false;
    for (const id of candidates) {
      const appearance = colors.get(id);
      if (appearance) {
        if (appearance.unpass) notWalkable = true;
        if (color === 255 && appearance.color !== undefined) {
          color = appearance.color;
          matchedIds++;
        }
      }
    }
    const { block, bx, by } = getBlock(x, y, z);
    const localX = x % BLOCK;
    const localY = y % BLOCK;
    const offset = (localY * BLOCK + localX) * TILE_BYTES;
    block[offset] = 1 | (notWalkable ? 2 | 4 : 0); // seen; unpass items block walking and pathfinding.
    block[offset + 1] = color;
    block[offset + 2] = 10;
    tiles++;
    if (color !== 255) colored++;
  });

  reader.parse();
  if (!tiles || !blocks.size) throw new Error('The OTBM map produced no minimap tiles');

  const records = [...blocks.entries()].map(([key, data]) => {
    const [z, bx, by] = key.split(':').map(Number);
    return { z, bx, by, data };
  }).sort((a, b) => a.z - b.z || a.by - b.by || a.bx - b.bx);

  const chunks = [];
  const u16 = (n) => { const b = Buffer.alloc(2); b.writeUInt16LE(n); return b; };
  const u32 = (n) => { const b = Buffer.alloc(4); b.writeUInt32LE(n); return b; };
  const description = Buffer.from('OTMM 1.0', 'ascii');
  const headerStart = 4 + 2 + 2 + 4 + 2 + description.length;
  chunks.push(u32(0x4d4d544f), u16(headerStart), u16(1), u32(0), u16(description.length), description);
  for (const record of records) {
    const compressed = zlib.deflateSync(record.data, { level: 3 });
    if (compressed.length > 0xffff) throw new Error('Compressed OTMM block exceeds format limit');
    const prefix = Buffer.alloc(7);
    prefix.writeUInt16LE(record.bx * BLOCK, 0);
    prefix.writeUInt16LE(record.by * BLOCK, 2);
    prefix[4] = record.z;
    prefix.writeUInt16LE(compressed.length, 5);
    chunks.push(prefix, compressed);
  }
  const end = Buffer.alloc(5);
  end.writeUInt16LE(0xffff, 0);
  end.writeUInt16LE(0xffff, 2);
  end[4] = 0xff;
  chunks.push(end);
  const output = Buffer.concat(chunks);
  const temp = `${outputPath}.new`;
  fs.writeFileSync(temp, output);

  // Validate the generated OTMM framing and each zlib block before replacing the bundled map.
  let p = headerStart;
  let checked = 0;
  while (p + 5 <= output.length) {
    const x = output.readUInt16LE(p);
    const y = output.readUInt16LE(p + 2);
    const z = output[p + 4];
    p += 5;
    if (x === 0xffff || y === 0xffff || z === 0xff) break;
    const len = output.readUInt16LE(p); p += 2;
    const decoded = zlib.inflateSync(output.subarray(p, p + len));
    if (decoded.length !== BLOCK * BLOCK * TILE_BYTES) throw new Error('Invalid decompressed OTMM block size');
    p += len;
    checked++;
  }
  if (checked !== records.length || p !== output.length) throw new Error('OTMM validation failed');
  fs.renameSync(temp, outputPath);
  console.log(JSON.stringify({ outputPath, sourceMap: mapPath, tiles, colored, colorCoverage: `${(colored * 100 / tiles).toFixed(1)}%`, matchedItemReferences: matchedIds, blocks: records.length, bytes: output.length }));
}

try { generate(); }
catch (error) { console.error(error.stack || error); process.exitCode = 1; }
