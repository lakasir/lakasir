/**
 * IndexedDB of the offline till. One database per session scope (user + shop, see
 * OfflineSnapshot::scope()), so a shared device never shows or sends another cashier's
 * sales. A small meta database remembers the current scope and the sync endpoint for
 * the standalone offline page and for Background Sync in the service worker.
 *
 * Stores: kv {key, value} (snapshot parts, offline cart), products {id, ...},
 * outbox {client_reference, status, payload, local, result, ...}.
 */
export const META_DB = 'lakasir-app-offline-meta'
export const DB_VERSION = 1

const request = (req) => new Promise((resolve, reject) => {
  req.onsuccess = () => resolve(req.result)
  req.onerror = () => reject(req.error)
})

const openDb = (name, version, upgrade) => new Promise((resolve, reject) => {
  const req = indexedDB.open(name, version)
  req.onupgradeneeded = () => upgrade(req.result)
  req.onsuccess = () => resolve(req.result)
  req.onerror = () => reject(req.error)
  req.onblocked = () => reject(new Error('IndexedDB blocked'))
})

export const dbName = (scope) => 'lakasir-app-' + String(scope || 'guest').slice(0, 24)

export class OfflineDb {
  constructor (scope) {
    this.name = dbName(scope)
    this.db = null
  }

  async open () {
    if (this.db) return this.db

    this.db = await openDb(this.name, DB_VERSION, (db) => {
      if (!db.objectStoreNames.contains('kv')) db.createObjectStore('kv', { keyPath: 'key' })
      if (!db.objectStoreNames.contains('products')) db.createObjectStore('products', { keyPath: 'id' })
      if (!db.objectStoreNames.contains('outbox')) {
        const outbox = db.createObjectStore('outbox', { keyPath: 'client_reference' })
        outbox.createIndex('status', 'status')
      }
    })
    this.db.onversionchange = () => { this.db.close(); this.db = null }

    return this.db
  }

  async tx (stores, mode, run) {
    const db = await this.open()

    return new Promise((resolve, reject) => {
      const transaction = db.transaction(stores, mode)
      let result
      Promise.resolve(run(transaction)).then((value) => { result = value }, reject)
      transaction.oncomplete = () => resolve(result)
      transaction.onerror = () => reject(transaction.error)
      transaction.onabort = () => reject(transaction.error)
    })
  }

  async get (store, key) {
    return this.tx([store], 'readonly', (t) => request(t.objectStore(store).get(key)))
  }

  async all (store) {
    return this.tx([store], 'readonly', (t) => request(t.objectStore(store).getAll()))
  }

  async put (store, value) {
    return this.tx([store], 'readwrite', (t) => request(t.objectStore(store).put(value)))
  }

  async delete (store, key) {
    return this.tx([store], 'readwrite', (t) => request(t.objectStore(store).delete(key)))
  }

  async getValue (key, fallback = null) {
    const row = await this.get('kv', key)
    return row ? row.value : fallback
  }

  async setValue (key, value) {
    return this.put('kv', { key, value })
  }

  async replaceProducts (products) {
    return this.tx(['products'], 'readwrite', (t) => {
      const store = t.objectStore('products')
      store.clear()
      ;(products || []).forEach((product) => store.put(product))
    })
  }
}

export const meta = {
  async open () {
    return openDb(META_DB, 1, (db) => {
      if (!db.objectStoreNames.contains('meta')) db.createObjectStore('meta', { keyPath: 'key' })
    })
  },

  async get (key) {
    const db = await this.open()
    try {
      return await request(db.transaction('meta', 'readonly').objectStore('meta').get(key))
    } finally {
      db.close()
    }
  },

  async put (value) {
    const db = await this.open()
    try {
      return await request(db.transaction('meta', 'readwrite').objectStore('meta').put(value))
    } finally {
      db.close()
    }
  },
}
