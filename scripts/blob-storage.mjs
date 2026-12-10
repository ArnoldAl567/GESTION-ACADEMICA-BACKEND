import { put, get, del } from '@vercel/blob';
import { createReadStream, createWriteStream } from 'node:fs';
import { pipeline } from 'node:stream/promises';
import { Readable } from 'node:stream';

const [operation, pathname, file, contentType] = process.argv.slice(2);
if (!pathname || pathname.startsWith('/') || pathname.split('/').includes('..')) {
  throw new Error('Ruta de archivo no válida.');
}
try {
  if (operation === 'put') {
    await put(pathname, createReadStream(file), {
      access: 'private', addRandomSuffix: false, allowOverwrite: false, contentType,
    });
    process.stdout.write(JSON.stringify({ ok: true }));
  } else if (operation === 'get') {
    const result = await get(pathname, { access: 'private' });
    if (!result || result.statusCode !== 200) {
      process.stdout.write(JSON.stringify({ found: false }));
    } else {
      await pipeline(Readable.fromWeb(result.stream), createWriteStream(file, { mode: 0o600 }));
      process.stdout.write(JSON.stringify({ found: true }));
    }
  } else if (operation === 'delete') {
    await del(pathname);
    process.stdout.write(JSON.stringify({ ok: true }));
  } else {
    throw new Error('Operación no válida.');
  }
} catch {
  // Los detalles del proveedor pueden contener URLs privadas o credenciales.
  process.stderr.write('No se pudo completar la operación de almacenamiento privado.');
  process.exitCode = 1;
}
