import {readFileSync, readdirSync, lstatSync, mkdirSync, writeFileSync} from 'node:fs';
import {deflateRawSync} from 'node:zlib';
import path from 'node:path';
import {fileURLToPath} from 'node:url';

const repoRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const textExtension = /\.(?:php|js|mjs|ts|tsx|css|html|md|txt|json|xml|svg|yml|yaml|twig)$/i;
const dosDate = ((2020-1980) << 9) | (1 << 5) | 1;
const dosTime = 0;
const crcTable = new Uint32Array(256);
for (let index=0; index<256; index++) {
  let value=index;
  for (let bit=0; bit<8; bit++) value=(value & 1) ? ((value >>> 1) ^ 0xedb88320) : (value >>> 1);
  crcTable[index]=value >>> 0;
}
function crc32(data) {
  let crc=0xffffffff;
  for (const byte of data) crc=crcTable[(crc ^ byte) & 0xff] ^ (crc >>> 8);
  return (crc ^ 0xffffffff) >>> 0;
}
function walk(root, relative, result) {
  if (relative.startsWith('/') || relative.includes('\\') || relative.split('/').includes('..')) {
    throw new Error(`Unsafe archive path: ${relative}`);
  }
  const absolute=path.join(root,relative);
  const stat=lstatSync(absolute);
  if (stat.isSymbolicLink()) throw new Error(`Archive cannot contain a symbolic link: ${relative}`);
  if (stat.isDirectory()) {
    for (const name of readdirSync(absolute).sort()) walk(root,path.posix.join(relative,name),result);
  } else if (stat.isFile()) {
    const raw=readFileSync(absolute);
    const content=textExtension.test(relative)
      ? Buffer.from(raw.toString('utf8').replace(/\r\n?/g,'\n'),'utf8') : raw;
    result.set(relative.replaceAll(path.sep,'/'),content);
  } else throw new Error(`Unsupported archive entry: ${relative}`);
}
export function runtimePaths(root) {
  const required=['composer.json','src/php','src/php/Config/GeneratedBuildConfig.php','assets/admin','LICENSE','TRADEMARKS.md','THIRD_PARTY_NOTICES.txt'];
  for (const entry of required) {
    lstatSync(path.join(root,entry));
  }
  return ['composer.json','src/php','assets','LICENSE','TRADEMARKS.md','THIRD_PARTY_NOTICES.txt'];
}
export function createArchive(root, destination, includePaths=runtimePaths(root), transform=null) {
  const entries=new Map();
  for (const include of includePaths) walk(root,include,entries);
  if (transform !== null) {
    for (const [name,data] of entries) {
      const altered=transform(name,data);
      if (altered === null) entries.delete(name);
      else if (Buffer.isBuffer(altered)) entries.set(name,altered);
      else throw new Error(`Invalid archive transform result: ${name}`);
    }
  }
  const local=[];
  const central=[];
  let offset=0;
  for (const name of [...entries.keys()].sort()) {
    const nameBytes=Buffer.from(name,'utf8');
    const data=entries.get(name);
    const compressed=deflateRawSync(data,{level:9});
    const crc=crc32(data);
    const header=Buffer.alloc(30);
    header.writeUInt32LE(0x04034b50,0);
    header.writeUInt16LE(20,4);
    header.writeUInt16LE(0x0800,6);
    header.writeUInt16LE(8,8);
    header.writeUInt16LE(dosTime,10);
    header.writeUInt16LE(dosDate,12);
    header.writeUInt32LE(crc,14);
    header.writeUInt32LE(compressed.length,18);
    header.writeUInt32LE(data.length,22);
    header.writeUInt16LE(nameBytes.length,26);
    local.push(header,nameBytes,compressed);
    const c=Buffer.alloc(46);
    c.writeUInt32LE(0x02014b50,0);
    c.writeUInt16LE(20,4);
    c.writeUInt16LE(20,6);
    c.writeUInt16LE(0x0800,8);
    c.writeUInt16LE(8,10);
    c.writeUInt16LE(dosTime,12);
    c.writeUInt16LE(dosDate,14);
    c.writeUInt32LE(crc,16);
    c.writeUInt32LE(compressed.length,20);
    c.writeUInt32LE(data.length,24);
    c.writeUInt16LE(nameBytes.length,28);
    c.writeUInt32LE(0,38);
    c.writeUInt32LE(offset,42);
    central.push(c,nameBytes);
    offset+=30+nameBytes.length+compressed.length;
  }
  const centralLength=central.reduce((n,b)=>n+b.length,0);
  const eocd=Buffer.alloc(22);
  eocd.writeUInt32LE(0x06054b50,0);
  eocd.writeUInt16LE(entries.size,8);
  eocd.writeUInt16LE(entries.size,10);
  eocd.writeUInt32LE(centralLength,12);
  eocd.writeUInt32LE(offset,16);
  mkdirSync(path.dirname(destination),{recursive:true});
  writeFileSync(destination,Buffer.concat([...local,...central,eocd]));
  return entries.size;
}

if (process.argv[1] && path.resolve(process.argv[1])===fileURLToPath(import.meta.url)) {
  if (process.argv.length !== 2) throw new Error('Usage: npm run zip:release');
  const manifest=JSON.parse(readFileSync(path.join(repoRoot,'package.json'),'utf8'));
  const composer=JSON.parse(readFileSync(path.join(repoRoot,'composer.json'),'utf8'));
  if (typeof manifest.name !== 'string' || !/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(manifest.name) ||
      typeof manifest.version !== 'string' || !/^\d+\.\d+\.\d+$/.test(manifest.version) ||
      composer.name !== `kladero/${manifest.name}`) {
    throw new Error('Invalid public package name/version or Composer package mismatch.');
  }
  const output=path.join(repoRoot,'dist',`${manifest.name}-${manifest.version}.zip`);
  const count=createArchive(repoRoot,output);
  console.log(`Wrote ${output}: ${count} runtime files.`);
}
