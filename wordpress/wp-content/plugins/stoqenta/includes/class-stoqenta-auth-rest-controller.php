<?php

declare(strict_types=1);

namespace Stoqenta\Core;

use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

final class Auth_REST_Controller
{
    private const NAMESPACE = 'stoqenta/v1';
    public function __construct(private readonly Auth_Service $auth, private readonly Registration_Service $registration, private readonly Email_Verification_Service $verification) {}

    public function register_routes(): void
    {
        register_rest_route(self::NAMESPACE, '/auth/register', array('methods'=>WP_REST_Server::CREATABLE,'callback'=>array($this,'register'),'permission_callback'=>'__return_true'));
        register_rest_route(self::NAMESPACE, '/auth/email-otp/request', array('methods'=>WP_REST_Server::CREATABLE,'callback'=>array($this,'request_email_otp'),'permission_callback'=>'__return_true'));
        register_rest_route(self::NAMESPACE, '/auth/email-otp/verify', array('methods'=>WP_REST_Server::CREATABLE,'callback'=>array($this,'verify_email_otp'),'permission_callback'=>'__return_true'));
        register_rest_route(self::NAMESPACE, '/auth/register-verified', array('methods'=>WP_REST_Server::CREATABLE,'callback'=>array($this,'register_verified'),'permission_callback'=>'__return_true'));
        register_rest_route(self::NAMESPACE, '/auth/login', array('methods'=>WP_REST_Server::CREATABLE,'callback'=>array($this,'login'),'permission_callback'=>'__return_true'));
        register_rest_route(self::NAMESPACE, '/auth/refresh', array('methods'=>WP_REST_Server::CREATABLE,'callback'=>array($this,'refresh'),'permission_callback'=>'__return_true'));
        register_rest_route(self::NAMESPACE, '/auth/logout', array('methods'=>WP_REST_Server::CREATABLE,'callback'=>array($this,'logout'),'permission_callback'=>static fn():bool=>is_user_logged_in()));
    }

    public function register(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try { return new WP_REST_Response($this->registration->register((array)$request->get_json_params()), 201); }
        catch (RuntimeException $e) { return $this->error($e); }
    }

    public function request_email_otp(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try { return new WP_REST_Response($this->verification->request((string)(((array)$request->get_json_params())['email']??''))); }
        catch (RuntimeException $e) { return $this->error($e); }
    }

    public function verify_email_otp(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $data=(array)$request->get_json_params();
        try { return new WP_REST_Response(array('verification_token'=>$this->verification->verify((string)($data['email']??''),(string)($data['code']??'')))); }
        catch (RuntimeException $e) { return $this->error($e); }
    }

    public function register_verified(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $data=(array)$request->get_json_params();
        try { $this->verification->consume((string)($data['email']??''),(string)($data['email_verification_token']??'')); return new WP_REST_Response($this->registration->register($data),201); }
        catch (RuntimeException $e) { return $this->error($e); }
    }

    public function login(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $data=(array)$request->get_json_params();
        try { return new WP_REST_Response($this->auth->login(sanitize_text_field((string)($data['identity']??'')),(string)($data['password']??''),sanitize_text_field((string)($data['device_id']??'')),sanitize_text_field((string)($data['device_name']??'')))); }
        catch (RuntimeException $e) { return $this->error($e,401); }
    }

    public function refresh(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try { return new WP_REST_Response($this->auth->refresh((string)(((array)$request->get_json_params())['refresh_token']??''))); }
        catch (RuntimeException $e) { return $this->error($e,401); }
    }

    public function logout(WP_REST_Request $request): WP_REST_Response
    {
        if (preg_match('/^Bearer\s+([A-Za-z0-9_-]+)$/i',(string)$request->get_header('Authorization'),$matches)) $this->auth->logout($matches[1]);
        return new WP_REST_Response(array('logged_out'=>true));
    }

    private function error(RuntimeException $e,int $default=400): WP_Error
    {
        $code=sanitize_key($e->getMessage());
        $status='registration_rate_limited'===$code?429:$default;
        return new WP_Error('stoqenta_'.$code,__('The request could not be completed.','stoqenta'),array('status'=>$status,'reason'=>$code));
    }
}
