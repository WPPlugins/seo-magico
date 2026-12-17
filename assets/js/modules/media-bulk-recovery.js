/* global window, navigator, localStorage */
(function (root, factory) {
	'use strict';
	var api = factory();
	if ( typeof module === 'object' && module.exports ) {
		module.exports = api;
	}
	if ( root ) {
		root.SMGMediaBulkRecovery = api;
	}
}( typeof window !== 'undefined' ? window : ( typeof globalThis !== 'undefined' ? globalThis : this ), function () {
	'use strict';

	var VERSION = 1;
	var TTL_MS = 14 * 24 * 60 * 60 * 1000;
	var MAX_ITEMS = 200;
	var MAX_ATTEMPTS = 3;
	var MAX_RETRY_AFTER_SECONDS = 24 * 60 * 60;
	var MAX_AUTOMATIC_WAIT_MS = 30000;
	var memoryLeases = {};

	function clampInteger( value, min, max ) {
		var number = Number( value );
		return Number.isFinite( number ) ? Math.max( min, Math.min( max, Math.floor( number ) ) ) : min;
	}

	function shortCode( value ) {
		var code = String( value || '' ).toLowerCase();
		return /^[a-z0-9_-]{2,64}$/.test( code ) ? code : 'request_failed';
	}

	function hashScope( value ) {
		var hash = 2166136261;
		var index;
		for ( index = 0; index < value.length; index += 1 ) {
			hash ^= value.charCodeAt( index );
			hash = Math.imul( hash, 16777619 );
		}
		return ( hash >>> 0 ).toString( 36 );
	}

	function makeStorageKey( siteUrl, userId ) {
		return 'smg_media_bulk_v1_' + hashScope( String( siteUrl || '' ) + '|' + String( clampInteger( userId, 0, 2147483647 ) ) );
	}

	function makeId( prefix, randomUUID, now, random ) {
		var uuid = typeof randomUUID === 'function' ? randomUUID() : '';
		return prefix + '-' + ( uuid || ( Number( now() ).toString( 36 ) + '-' + Math.floor( random() * 0x100000000 ).toString( 36 ) ) );
	}

	function validId( value ) {
		return /^[a-z0-9_-]{8,128}$/i.test( String( value || '' ) );
	}

	function safeItem( item ) {
		var id = Number(item && item.id);
		if ( !Number.isSafeInteger(id) || id < 1 || id > 2147483647 ) {
			return null;
		}
		return {
			id: id,
			uid: /^[a-z0-9_-]{1,128}$/i.test( String( item.uid || '' ) ) ? String( item.uid ) : '',
			operation_id: validId( item.operation_id ) ? String( item.operation_id ) : '',
			request_id: validId( item.request_id ) ? String( item.request_id ) : '',
			status: [ 'pending', 'processing', 'completed', 'failed', 'skipped', 'uncertain' ].indexOf( item.status ) !== -1 ? item.status : 'pending',
			attempts: clampInteger( item.attempts, 0, MAX_ATTEMPTS ),
			error_code: item.error_code ? shortCode( item.error_code ) : '',
			http_status: clampInteger( item.http_status, 0, 599 ),
			cause_code: item.cause_code ? shortCode(item.cause_code) : '',
			cause_http: clampInteger(item.cause_http,0,599),
			retry_at: clampInteger( item.retry_at, 0, Number.MAX_SAFE_INTEGER ),
			model_requested: /^[A-Za-z0-9._:/-]{1,180}$/.test(String(item.model_requested||''))?String(item.model_requested):'',
            model_used: /^[A-Za-z0-9._:/-]{1,180}$/.test(String(item.model_used||''))?String(item.model_used):'',
            validation_issue: /^[a-z0-9_]{1,100}$/.test(String(item.validation_issue||''))?String(item.validation_issue):'',
            coverage: clampInteger( item.coverage, 0, 100 ), finished_at: clampInteger(item.finished_at,0,Number.MAX_SAFE_INTEGER)
		};
	}

	function safeState( value, now, makeOperationId, makeRequestId ) {
		var items;
		if ( ! value || value.version !== VERSION || ! validId( value.job_id ) || ! Array.isArray( value.items ) || ! value.items.length || value.items.length > MAX_ITEMS ) {
			return null;
		}
		if ( Number( value.expires_at ) <= now() || Number( value.created_at ) > now() + 60000 ) {
			return null;
		}
		items = value.items.map( safeItem ).filter( Boolean );
		if ( items.length !== value.items.length ) {
			return null;
		}
		items.forEach( function ( item ) {
			if ( ! item.operation_id ) item.operation_id = makeOperationId();
			if ( ! item.request_id ) item.request_id = makeRequestId();
			if ( 'processing' === item.status ) { item.status = 'uncertain'; item.error_code = 'bulk_outcome_unknown'; }
		} );
		return {
			version: VERSION,
			job_id: String( value.job_id ),
			created_at: clampInteger( value.created_at, 0, Number.MAX_SAFE_INTEGER ),
			updated_at: clampInteger( value.updated_at, 0, Number.MAX_SAFE_INTEGER ),
			expires_at: clampInteger( value.expires_at, 0, Number.MAX_SAFE_INTEGER ),
			status: [ 'running', 'paused', 'waiting', 'completed', 'completed_with_errors' ].indexOf( value.status ) !== -1 ? value.status : 'paused',
			pause_reason: /^[a-z0-9_-]{1,64}$/.test( String( value.pause_reason || '' ) ) ? String( value.pause_reason || '' ) : '',
			resume_at: clampInteger( value.resume_at, 0, Number.MAX_SAFE_INTEGER ),
			items: items
		};
	}

	function summarize( state ) {
		var summary = { total: 0, completed: 0, pending: 0, failed: 0, skipped: 0, uncertain: 0 };
		if ( ! state || ! Array.isArray( state.items ) ) return summary;
		summary.total = state.items.length;
		state.items.forEach( function ( item ) {
			if ( 'completed' === item.status ) summary.completed += 1;
			else if ( 'failed' === item.status ) summary.failed += 1;
			else if ( 'skipped' === item.status ) summary.skipped += 1;
			else if ( 'uncertain' === item.status ) summary.uncertain += 1;
			else summary.pending += 1;
		} );
		return summary;
	}

	function normalizeFailure( result ) {
		var status = clampInteger( result && result.status, 0, 599 );
		var code = shortCode( result && ( result.error_code || result.code ) );
		// A service outage must never be interpreted as confirmed daily quota exhaustion.
		if ([502,503].indexOf(status)!==-1 && ['provider_daily_quota_exhausted','daily_quota_exceeded','gemini_quota_exceeded','quota_exceeded'].indexOf(code)!==-1) code='provider_unavailable';
		var retryAfter = clampInteger( result && result.retry_after, 0, MAX_RETRY_AFTER_SECONDS );
		return {
			status: status,
			code: code,
			cause_code: result && result.cause_code ? shortCode(result.cause_code) : '',
			cause_http: clampInteger(result && result.cause_http,0,599),
			retry_after: retryAfter,
			retryable: !!( result && result.retryable ) || [ 0, 408, 425, 429, 502, 503, 504 ].indexOf( status ) !== -1,
			message: typeof ( result && result.message ) === 'string' ? result.message.slice( 0, 500 ) : ''
		};
	}

	function isDailyQuota( failure ) {
		return failure.status !== 503 && failure.status !== 502 && failure.status !== 504 && [ 'provider_daily_quota_exhausted', 'daily_quota_exceeded', 'service_daily_quota_exhausted' ].indexOf( failure.code ) !== -1;
	}

	function isBatchFatal( failure ) {
		return ([402,403].indexOf(failure.status)!==-1 && failure.code==='provider_insufficient_credits') || [ 'missing_api_key', 'invalid_api_key', 'provider_key_rejected', 'provider_api_key_invalid', 'provider_permission_denied', 'provider_credential_required', 'installation_unauthorized', 'installation_origin_mismatch', 'license_inactive', 'pro_required' ].indexOf( failure.code ) !== -1 && [401,403].indexOf(failure.status)!==-1;
	}

	function isBusy( failure ) {
		// Known lock conflicts warrant a cooldown before the next image.
		return [ 'ai_resource_busy', 'ai_user_busy', 'ai_global_limit', 'async_job_busy' ].indexOf( failure.code ) !== -1;
	}

	function retryDelay( failure, attempt, random ) {
		var exponential = Math.min( 30000, 1000 * Math.pow( 2, Math.max( 0, attempt - 1 ) ) );
		var jittered = Math.round( exponential * ( 0.75 + Math.max( 0, Math.min( 1, random() ) ) * 0.5 ) );
		return Math.max( jittered, failure.retry_after * 1000 );
	}

	function createBrowserLock( storage, storageKey, options ) {
		options = options || {};
		var now = options.now || Date.now;
		var uuid = options.randomUUID || function () { return makeId( 'lease', function () { return ''; }, now, Math.random ); };
		var lockName = 'smg-media-bulk-' + hashScope( String( storageKey || '' ) );
		var leaseKey = String( storageKey || lockName ) + '_lease';
		var leaseMs = clampInteger( options.leaseMs, 15000, 120000 ) || 30000;

		return {
			runExclusive: async function ( name, callback ) {
				var browser = options.navigator || ( typeof navigator !== 'undefined' ? navigator : null );
				if ( browser && browser.locks && typeof browser.locks.request === 'function' ) {
					return browser.locks.request( lockName + ':' + name, { mode: 'exclusive', ifAvailable: true }, async function ( lock ) {
						if ( ! lock ) return { acquired: false };
						return { acquired: true, value: await callback() };
					} );
				}

				var token = uuid();
				var current = null;
				var timer = null;
				var acquired = false;
				try {
					if ( storage && typeof storage.getItem === 'function' && typeof storage.setItem === 'function' ) {
						current = JSON.parse( storage.getItem( leaseKey ) || 'null' );
						if ( current && Number( current.expires_at ) > now() ) return { acquired: false };
						storage.setItem( leaseKey, JSON.stringify( { token: token, expires_at: now() + leaseMs } ) );
						current = JSON.parse( storage.getItem( leaseKey ) || 'null' );
						acquired = !!( current && current.token === token );
						if ( ! acquired ) return { acquired: false };
						if ( typeof setInterval === 'function' ) {
							timer = setInterval( function () {
								try {
									current = JSON.parse( storage.getItem( leaseKey ) || 'null' );
									if ( current && current.token === token ) storage.setItem( leaseKey, JSON.stringify( { token: token, expires_at: now() + leaseMs } ) );
								} catch ( ignore ) {}
							}, Math.max( 1000, Math.floor( leaseMs / 3 ) ) );
						}
					} else {
						current = memoryLeases[ lockName ];
						if ( current && current.expires_at > now() ) return { acquired: false };
						memoryLeases[ lockName ] = { token: token, expires_at: now() + leaseMs };
						acquired = true;
					}
					return { acquired: true, value: await callback() };
				} finally {
					if ( timer ) clearInterval( timer );
					if ( acquired ) {
						try {
							if ( storage && typeof storage.getItem === 'function' ) {
								current = JSON.parse( storage.getItem( leaseKey ) || 'null' );
								if ( current && current.token === token ) storage.removeItem( leaseKey );
							} else if ( memoryLeases[ lockName ] && memoryLeases[ lockName ].token === token ) {
								delete memoryLeases[ lockName ];
							}
						} catch ( ignore ) {}
					}
				}
			}
		};
	}

	function Runner( options ) {
		options = options || {};
		this.storage = options.storage || null;
		this.storageKey = String( options.storageKey || '' );
		this.now = options.now || Date.now;
		this.random = options.random || Math.random;
		this.randomUUID = options.randomUUID || function () {
			return typeof crypto !== 'undefined' && crypto.randomUUID ? crypto.randomUUID() : '';
		};
		this.lockStatus = typeof options.lockStatus==='function'?options.lockStatus:null;
		this.request = options.request || function () { return Promise.resolve( { success: false, status: 500, error_code: 'request_unavailable' } ); };
		this.wait = options.wait || function ( milliseconds ) { return new Promise( function ( resolve ) { setTimeout( resolve, milliseconds ); } ); };
		this.lock = options.lock || createBrowserLock( this.storage, this.storageKey, { now: this.now, randomUUID: this.randomUUID } );
		this.onChange = options.onChange || function () {};
		this.minimumIntervalMs = clampInteger( options.minimumIntervalMs, 0, 120000 );
		this.maxAttempts = clampInteger( options.maxAttempts || MAX_ATTEMPTS, 1, MAX_ATTEMPTS );
		this.maxAutomaticWaitMs = clampInteger( options.maxAutomaticWaitMs || MAX_AUTOMATIC_WAIT_MS, 1000, 120000 );
		this.state = null;
		this.running = false;
		this.pauseRequested = false;
		this.cancelRequested = false;
		this.cancelWake = null;
		this.storageAvailable = !!( this.storage && typeof this.storage.getItem === 'function' && typeof this.storage.setItem === 'function' );
	}

	Runner.prototype.makeOperationId = function () { return makeId( 'op', this.randomUUID, this.now, this.random ); };
	Runner.prototype.makeRequestId = function () { return makeId( 'req', this.randomUUID, this.now, this.random ); };
	Runner.prototype.makeJobId = function () { return makeId( 'bulk', this.randomUUID, this.now, this.random ); };

	Runner.prototype._emit = function () {
		try { this.onChange( this.state, summarize( this.state ), this.storageAvailable ); } catch ( ignore ) {}
	};

	Runner.prototype._save = function () {
		if ( ! this.state ) return false;
		this.state.updated_at = this.now();
		if ( this.storageAvailable ) {
			try {
				this.storage.setItem( this.storageKey, JSON.stringify( this.state ) );
			} catch ( ignore ) {
				this.storageAvailable = false;
			}
		}
		this._emit();
		return this.storageAvailable;
	};

	Runner.prototype.load = function () {
		if ( ! this.storageAvailable ) return this.state;
		var raw;
		var value;
		try {
			raw = this.storageAvailable ? this.storage.getItem( this.storageKey ) : '';
			value = raw ? JSON.parse( raw ) : null;
		} catch ( ignore ) {
			this.storageAvailable = false;
			return this.state;
		}
		this.state = safeState( value, this.now, this.makeOperationId.bind( this ), this.makeRequestId.bind( this ) );
		if ( raw && ! this.state ) {
			try { this.storage.removeItem( this.storageKey ); } catch ( ignoreRemove ) {}
		}
		if ( this.state ) {
			this._emit();
		}
		return this.state;
	};

	Runner.prototype.summary = function () { return summarize( this.state ); };

	Runner.prototype.create = async function ( ids ) {
		var self = this;
		var values = ( Array.isArray( ids ) ? ids : [] ).map( Number ).filter( function(value){return Number.isSafeInteger(value)&&value>0&&value<=2147483647;} );
		values = values.filter( function ( value, index ) { return values.indexOf( value ) === index; } );
		if ( ! values.length || values.length > MAX_ITEMS ) return { ok: false, reason: 'invalid_batch', state: null };
		var locked = await this.lock.runExclusive( this.storageKey, async function () {
			var existing = self.load();
			if ( existing && [ 'completed', 'completed_with_errors' ].indexOf(existing.status) === -1 ) return { ok: false, reason: 'existing_batch', state: existing };
			self.cancelRequested = false;
			self.pauseRequested = false;
			var timestamp = self.now();
			self.state = {
				version: VERSION,
				job_id: self.makeJobId(),
				created_at: timestamp,
				updated_at: timestamp,
				expires_at: timestamp + TTL_MS,
				status: 'paused',
				pause_reason: 'ready',
				resume_at: 0,
				items: values.map( function ( id ) {
					return { id: id, uid: '', operation_id: self.makeOperationId(), request_id: self.makeRequestId(), status: 'pending', attempts: 0, error_code: '', http_status: 0, retry_at: 0, coverage: 0 };
				} )
			};
			self._save();
			return { ok: true, state: self.state };
		} );
		return locked && locked.acquired ? locked.value : { ok: false, reason: 'busy', state: this.state };
	};

	Runner.prototype.pause = function () {
		this.pauseRequested = true;
		if ( this.state && ! this.running ) {
			this.state.status = 'paused';
			this.state.pause_reason = 'user_paused';
			this.state.resume_at = 0;
			this._save();
		}
	};

	Runner.prototype.resume = function () {
		if ( this.cancelRequested ) return Promise.resolve({ reason: 'cancelled', state: null });
		this.pauseRequested = false;
		return this.run();
	};

	Runner.prototype.retryFailed = async function () {
		var self = this;
		var result = await this.lock.runExclusive( this.storageKey, async function () {
			var current = self.load();
			if ( ! current || ['running','completed','completed_with_errors'].indexOf(current.status)!==-1 ) return { ok: false, reason: 'no_batch', state: current };
			if ( current.resume_at > self.now() ) return { ok: false, reason: 'waiting', state: current };
			var retried = 0;
			current.items.forEach( function ( item ) {
				if ( 'failed' !== item.status ) return;
				item.status = 'pending';
				item.attempts = 0;
				item.error_code = '';
				item.http_status = 0;
				item.cause_code = ''; item.cause_http = 0;
				item.retry_at = 0;
				item.operation_id = self.makeOperationId();
				item.request_id = self.makeRequestId();
				retried += 1;
			} );
			current.status = 'paused';
			current.pause_reason = retried ? 'ready' : current.pause_reason;
			current.resume_at = 0;
			self.state = current;
			self._save();
			return { ok: retried > 0, retried: retried, state: current };
		} );
		if ( result && result.acquired && result.value && result.value.ok ) return this.run();
		return result && result.acquired ? result.value : { ok: false, reason: 'busy', state: this.state };
	};

	Runner.prototype._discard = function () {
		try { if ( this.storageAvailable ) this.storage.removeItem( this.storageKey ); } catch ( ignore ) { this.storageAvailable = false; }
		this.state = null;
		this._emit();
	};
	Runner.prototype._finish = function ( reason, code ) {
		if (!this.state) return;
		var stamp=this.now();
		this.state.items.forEach(function(item) {
			if (item.status === 'processing') { item.status = 'uncertain'; item.error_code = 'bulk_outcome_unknown'; item.finished_at=stamp; }
			else if (item.status === 'pending') { item.status = 'skipped'; item.error_code = code || 'batch_cancelled'; item.finished_at=stamp; }
		});
		var totals = summarize(this.state);
		this.state.status = totals.failed || (totals.uncertain && reason !== 'cancelled') ? 'completed_with_errors' : 'completed';
		this.state.pause_reason = reason || '';
		this.state.resume_at = 0;
		this._save();
	};
	Runner.prototype.cancel = async function () {
		this.cancelRequested = true;
		if (this.cancelWake) this.cancelWake();
		if (this.running) return { acquired: true, value: { ok: true, pending: true } };
		var self = this;
		return this.lock.runExclusive(this.storageKey, async function () {
			self.load();
			if (self.state && ['completed','completed_with_errors'].indexOf(self.state.status) === -1) self._finish('cancelled', 'batch_cancelled');
			return {ok:true};
		});
	};
	Runner.prototype._interruptibleWait = function (milliseconds) {
		var self = this;
		if (self.cancelRequested) return Promise.resolve();
		return Promise.race([self.wait(milliseconds), new Promise(function(resolve) { self.cancelWake = resolve; })]).finally(function(){ self.cancelWake = null; });
	};
	Runner.prototype.clear = function () { return this.cancel(); };
	// Dismiss only the finished batch, never cancel or remove another active batch.
	Runner.prototype.dismissCompleted = async function (jobId) {
		var self=this;
		return this.lock.runExclusive(this.storageKey,async function(){
			self.load();
			if (!self.state || self.state.job_id!==jobId || ['completed','completed_with_errors'].indexOf(self.state.status)===-1) return false;
			self._discard(); return true;
		});
	};

	Runner.prototype.run = async function () {
		var self = this;
		if (self.running) return { acquired: false, reason: 'busy', state: self.state };
		var locked = await self.lock.runExclusive(self.storageKey, async function () {
			self.running = true;
			try {
				var current = self.load();
				if (!current) return {reason:'no_batch',state:null};
				if (['completed','completed_with_errors'].indexOf(current.status) !== -1) return {reason:current.status,state:current};
				if (self.cancelRequested) { self._finish('cancelled','batch_cancelled'); return {reason:'cancelled',state:current}; }
				// An old interrupted job is never silently restarted by a second tab.
				var priorWait = Math.max(0,current.resume_at-self.now());
				current.status = 'running'; current.pause_reason = ''; current.resume_at = 0; self._save();
				if (priorWait) await self._interruptibleWait(priorWait);
				while (!self.cancelRequested) {
					var item = current.items.find(function(x){return x.status === 'pending';});
					if (!item) break;
					item.status = 'processing'; item.attempts += 1; self._save();
					var result;
					try { result = await self.request(item); } catch (error) { result = {status:0,error_code:'network_error'}; }
                    item.finished_at=self.now();
                    if(result){item.model_requested=String(result.model_requested||'');item.model_used=String(result.model_used||'');item.validation_issue=String(result.validation_issue||'');}
					if (result && (result.success === true || result.status === 'ok' || result.status === 'already_processed')) {
						item.status='completed'; item.error_code=''; item.http_status=200; item.cause_code=''; item.cause_http=0; item.coverage=clampInteger(result.coverage,0,100);
					} else if (self.cancelRequested) {
						item.status='uncertain'; item.error_code='bulk_outcome_unknown';
					} else {
						var failure = normalizeFailure(result || {});
						item.http_status=failure.status; item.error_code=failure.code; item.cause_code=failure.cause_code; item.cause_http=failure.cause_http;
						if (isDailyQuota(failure)) { item.status='failed'; self._finish('daily_quota',failure.code); break; }
						var uncertain = [0,408,504].indexOf(failure.status)!==-1 || ['bulk_outcome_unknown','bulk_save_incomplete','bulk_receipt_incomplete','provider_timeout','vnext_transport_error'].indexOf(failure.code)!==-1;
						// A known lock rejection happens before generation. It is not a failed AI result.
						item.status=(isBusy(failure)&&!uncertain)?'skipped':(uncertain?'uncertain':'failed');
						if (isBatchFatal(failure)) { self._finish('configuration_error',failure.code); break; }
                        if(failure.status===429&&!isBusy(failure)&&failure.retry_after===0){self._finish('rate_limited',failure.code);break;}
						self._save();
						// Skip this image. Respect the provider cooldown before the next one.
						if (current.items.some(function(x){return x.status==='pending';})) {
							var delay = Math.max(self.minimumIntervalMs, failure.retry_after*1000);
							current.resume_at=self.now()+delay; self._save();
							await self._interruptibleWait(delay);
                            if (self.lockStatus && (isBusy(failure)||uncertain)) {
                                var deadline=self.now()+190000;
                                while (!self.cancelRequested && self.now()<deadline) {
                                    var seconds=await self.lockStatus();
                                    if (self.cancelRequested || !(seconds>0)) break;
                                    var pollDelay=Math.min(5000,seconds*1000,deadline-self.now());
                                    if (pollDelay<=0) break;
                                    current.resume_at=self.now()+pollDelay; self._save();
                                    await self._interruptibleWait(pollDelay);
                                }
                            }
                            current.resume_at=0; self._save();
						}
						continue;
					}
					self._save();
					if (!self.cancelRequested && current.items.some(function(x){return x.status==='pending';})) await self._interruptibleWait(self.minimumIntervalMs);
				}
				if (['completed','completed_with_errors'].indexOf(current.status) === -1) self._finish(self.cancelRequested?'cancelled':'',self.cancelRequested?'batch_cancelled':'');
				return {reason:current.status,state:current};
			} catch (error) {
                if (self.state && ['completed','completed_with_errors'].indexOf(self.state.status)===-1) self._finish('interrupted','bulk_outcome_unknown');
                return {reason:'interrupted',state:self.state};
            } finally { self.running=false; self._emit(); }
		});
		return locked && locked.acquired ? {acquired:true,...(locked.value||{})} : {acquired:false,reason:'busy',state:self.state};
	};

	return {
		VERSION: VERSION,
		MAX_ITEMS: MAX_ITEMS,
		MAX_ATTEMPTS: MAX_ATTEMPTS,
		TTL_MS: TTL_MS,
		Runner: Runner,
		createBrowserLock: createBrowserLock,
		makeStorageKey: makeStorageKey,
		summarize: summarize,
		normalizeFailure: normalizeFailure
	};
}));
