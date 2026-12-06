const assert=require('node:assert/strict');
const {validate,passwordRules,countdownSeconds}=require('../assets/uam-auth.js');
for(const [p,key] of [['Abcdefghi1!','length'],['Abcdefghijk1','special'],['Abcdefghijk!','number'],['abcdefghij1!','uppercase']]){assert.equal(passwordRules(p)[key],false);assert.notEqual(validate('password',p,'register',{},200), '');}
assert.ok(Object.values(passwordRules('Abcdefghij1!')).every(Boolean));
assert.equal(validate('password','Abcdefghij1!','register',{},200),'');
assert.equal(validate('password','oldpass','login',{},256),'');
assert.equal(validate('new_password','A1!中文測試abcdef','password_otp_verify',{},200),'');
assert.equal(validate('password','Abcdefghi1  ','reset',{},200),'Meet all four password requirements.');
assert.equal(validate('password','A1!'+ 'a'.repeat(72),'reset',{},72),'This password is too long.');
assert.equal(countdownSeconds(60000,0),60);assert.equal(countdownSeconds(60000,1000),59);assert.equal(countdownSeconds(60000,59500),1);assert.equal(countdownSeconds(60000,60001),0);
console.log('PASS JavaScript password requirements, legacy login, length cap and countdown calculations');
