import * as SecureStore from 'expo-secure-store';

const ACCESS_KEY='stoqenta.access_token', REFRESH_KEY='stoqenta.refresh_token', SESSION_UNTIL_KEY='stoqenta.session_until';
export interface AuthTokens{access_token:string;refresh_token:string;token_type:'Bearer';expires_in:number;user_id:number}
export interface RegistrationInput{owner_name:string;business_name:string;store_name:string;email:string;mobile:string;password:string;business_category_id:number;country_code:string}
export interface OtpRequestResult{sent:boolean;expires_in:number;resend_after:number;development_code?:string}

export class AuthClient{
  constructor(private readonly apiBase:string){}
  async register(input:RegistrationInput):Promise<void>{await this.request('auth/register',{method:'POST',body:JSON.stringify(input)});}
  async requestEmailOtp(email:string):Promise<OtpRequestResult>{return this.request('auth/email-otp/request',{method:'POST',body:JSON.stringify({email})});}
  async verifyEmailOtp(email:string,code:string):Promise<string>{const result=await this.request<{verification_token:string}>('auth/email-otp/verify',{method:'POST',body:JSON.stringify({email,code})});return result.verification_token;}
  async registerVerified(input:RegistrationInput,token:string):Promise<void>{await this.request('auth/register-verified',{method:'POST',body:JSON.stringify({...input,email_verification_token:token})});}
  async login(identity:string,password:string,deviceId:string,deviceName:string):Promise<void>{const tokens=await this.request<AuthTokens>('auth/login',{method:'POST',body:JSON.stringify({identity,password,device_id:deviceId,device_name:deviceName})});await this.store(tokens);await this.setSessionUntilMidnight();}
  async loginWithGoogle(idToken:string,deviceId:string,deviceName:string):Promise<void>{const tokens=await this.request<AuthTokens>('auth/google',{method:'POST',body:JSON.stringify({id_token:idToken,device_id:deviceId,device_name:deviceName})});await this.store(tokens);await this.setSessionUntilMidnight();}
  async restoreDailySession():Promise<boolean>{const refreshToken=await SecureStore.getItemAsync(REFRESH_KEY);if(!refreshToken)return false;let sessionUntil=Number(await SecureStore.getItemAsync(SESSION_UNTIL_KEY));if(!sessionUntil){sessionUntil=await this.setSessionUntilMidnight()}if(Date.now()>=sessionUntil){await this.clearLocal();return false}try{await this.refresh();return true}catch{await this.clearLocal();return false}}
  async refresh():Promise<void>{const token=await SecureStore.getItemAsync(REFRESH_KEY);if(!token)throw new Error('not_authenticated');const tokens=await this.request<AuthTokens>('auth/refresh',{method:'POST',body:JSON.stringify({refresh_token:token})});await this.store(tokens);}
  async authenticated<T>(path:string,init:RequestInit={}):Promise<T>{let token=await SecureStore.getItemAsync(ACCESS_KEY);if(!token)throw new Error('not_authenticated');let response=await this.fetchBearer(path,init,token);if(response.status===401){await this.refresh();token=await SecureStore.getItemAsync(ACCESS_KEY);if(!token)throw new Error('not_authenticated');response=await this.fetchBearer(path,init,token)}const body=await this.responseBody(response);if(!response.ok)throw new Error(body.message??'The server could not complete this request. Please try again.');return body as T;}
  async logout():Promise<void>{const token=await SecureStore.getItemAsync(ACCESS_KEY);if(token)await this.fetchBearer('auth/logout',{method:'POST'},token).catch(()=>undefined);await this.clearLocal();}
  private fetchBearer(path:string,init:RequestInit,token:string){return fetch(this.apiBase+path,{...init,headers:{'Content-Type':'application/json',Authorization:`Bearer ${token}`,...init.headers}})}
  private async request<T=unknown>(path:string,init:RequestInit):Promise<T>{const response=await fetch(this.apiBase+path,{...init,headers:{'Content-Type':'application/json',...init.headers}}),body=await this.responseBody(response);if(!response.ok)throw new Error(body.message??'The server could not complete this request. Please try again.');return body as T;}
  private async responseBody(response:Response):Promise<Record<string,unknown>&{message?:string}>{const raw=await response.text();if(!raw)return {};try{const parsed=JSON.parse(raw);return parsed&&typeof parsed==='object'?parsed:{};}catch{return {message:response.ok?'The server returned an invalid response. Please try again.':'The server returned an unexpected response. The update remains safely on this device; please try Sync again.'};}}
  private async store(tokens:AuthTokens){await SecureStore.setItemAsync(ACCESS_KEY,tokens.access_token);await SecureStore.setItemAsync(REFRESH_KEY,tokens.refresh_token);}
  private async setSessionUntilMidnight():Promise<number>{const midnight=new Date();midnight.setHours(24,0,0,0);const value=midnight.getTime();await SecureStore.setItemAsync(SESSION_UNTIL_KEY,String(value));return value;}
  private async clearLocal(){await SecureStore.deleteItemAsync(ACCESS_KEY);await SecureStore.deleteItemAsync(REFRESH_KEY);await SecureStore.deleteItemAsync(SESSION_UNTIL_KEY);}
}
