import os, hmac, json
from datetime import datetime, timezone
from flask import Flask, request, jsonify, abort
import pymysql
from pymongo import MongoClient
import redis
app = Flask(__name__)
mongo = MongoClient(os.environ['MONGO_URI'], serverSelectionTimeoutMS=2000)
events = mongo.get_default_database().events
cache = redis.Redis(host=os.environ['REDIS_HOST'], decode_responses=True, socket_timeout=2)
def db():
    return pymysql.connect(host=os.environ['MYSQL_HOST'], user=os.environ['MYSQL_USER'], password=os.environ['MYSQL_PASSWORD'], database=os.environ['MYSQL_DATABASE'], cursorclass=pymysql.cursors.DictCursor, connect_timeout=3)
@app.before_request
def auth():
    if request.path != '/health' and not hmac.compare_digest(request.headers.get('X-API-Token',''), os.environ['API_TOKEN']):
        abort(401)
@app.get('/health')
def health():
    checks = {}
    for name, fn in [('mysql', lambda: db().close()), ('mongo', lambda: mongo.admin.command('ping')), ('redis', cache.ping)]:
        try: fn(); checks[name] = 'ok'
        except Exception: checks[name] = 'unavailable'
    return jsonify(checks), 200 if all(v == 'ok' for v in checks.values()) else 503
@app.post('/events')
def event():
    data = request.get_json()
    uid = int(data['user_id'])
    action = data['action']
    if action not in ['create','update','delete','toggle']: abort(400)
    cache.delete(f'stats:{uid}')
    events.insert_one({'user_id':uid,'action':action,'task_id':int(data['task_id']),'at':datetime.now(timezone.utc)})
    return jsonify(ok=True)
@app.get('/stats/<int:uid>')
def stats(uid):
    key = f'stats:{uid}'
    cached = cache.get(key)
    if cached: return jsonify(json.loads(cached))
    with db() as conn:
        with conn.cursor() as cur:
            cur.execute('SELECT COUNT(*) total, COALESCE(SUM(done),0) completed FROM tasks WHERE user_id=%s',(uid,))
            result = {k:int(v) for k,v in cur.fetchone().items()}
    result['recent_activity'] = [{'action':e['action'],'task_id':e['task_id'],'at':e['at'].isoformat()} for e in events.find({'user_id':uid}).sort('_id',-1).limit(10)]
    cache.setex(key,30,json.dumps(result))
    return jsonify(result)
