import fs from 'node:fs';
import mysql from 'mysql2/promise';

const GLOBAL_POOL_KEY = '__catatanTabunganTidbPool';

function buildSslConfig(host) {
  const isLocal = host === '127.0.0.1' || host === 'localhost';
  const sslEnv = (process.env.DB_SSL ?? (isLocal ? 'false' : 'true')).toLowerCase();
  if (sslEnv === 'false' || sslEnv === '0') {
    return undefined;
  }

  const sslVerify = (process.env.DB_SSL_VERIFY ?? 'true').toLowerCase() !== 'false';
  const sslConfig = {
    minVersion: 'TLSv1.2',
    rejectUnauthorized: sslVerify,
  };

  const caVal = (process.env.DB_SSL_CA || '').trim();
  if (caVal !== '') {
    if (caVal.includes('BEGIN CERTIFICATE')) {
      sslConfig.ca = caVal.replace(/\\n/g, '\n');
    } else if (fs.existsSync(caVal)) {
      sslConfig.ca = fs.readFileSync(caVal, 'utf8');
    }
  }

  return sslConfig;
}

/**
 * Mengembalikan connection pool MySQL/TiDB yang dipakai ulang di serverless invocation.
 */
export function getPool() {
  if (globalThis[GLOBAL_POOL_KEY]) {
    return globalThis[GLOBAL_POOL_KEY];
  }

  const host = (process.env.DB_HOST || '127.0.0.1').trim();
  const port = Number(process.env.DB_PORT || 4000);
  const database = (process.env.DB_NAME || 'tabungan_db').trim();
  const user = (process.env.DB_USER || 'root').trim();
  const password = process.env.DB_PASS ?? '';
  const tzOffset = (process.env.DB_TIMEZONE || '+07:00').trim();

  const pool = mysql.createPool({
    host,
    port,
    database,
    user,
    password,
    charset: 'utf8mb4',
    dateStrings: true,
    waitForConnections: true,
    connectionLimit: 5,
    maxIdle: 5,
    idleTimeout: 60000,
    enableKeepAlive: true,
    ssl: buildSslConfig(host),
  });

  // Sinkronkan zona waktu sesi SQL agar NOW()/CURDATE()/created_at sesuai WIB
  if (/^[+-]\d{2}:\d{2}$/.test(tzOffset)) {
    pool.on('connection', (conn) => {
      conn.query(`SET time_zone = '${tzOffset}'`);
    });
  }

  globalThis[GLOBAL_POOL_KEY] = pool;
  return pool;
}

export async function query(sql, params = []) {
  const pool = getPool();
  const [rows] = await pool.execute(sql, params);
  return rows;
}
