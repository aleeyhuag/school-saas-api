<?php
namespace App\Http\Controllers\Api\Auth;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use App\Services\AuditLogService;
use App\Services\AuthPayloadService;
use App\Services\SubscriptionService;
use Illuminate\Validation\ValidationException;
class LoginController extends Controller {
    public function __invoke(LoginRequest $request, AuditLogService $auditLogs, SubscriptionService $subscriptionService, AuthPayloadService $authPayload) {
        $v=$request->validated(); $identifier=trim($v['email']);
        if(str_contains($identifier,'@')){
            $candidates=User::where('email',strtolower($identifier))->with('school')->get();
        } else {
            // Students sign in with their admission number (no email to remember).
            $userIds=Student::withoutGlobalScopes()->whereRaw('LOWER(admission_number) = ?',[strtolower($identifier)])->whereNotNull('user_id')->pluck('user_id');
            $candidates=User::whereIn('id',$userIds)->with('school')->get();
        }
        $matches=$candidates->filter(fn($u)=>Hash::check($v['password'],$u->password));
        if($v['school_id'] ?? null) $matches=$matches->where('school_id',(int)$v['school_id']);
        if($matches->count() > 1) {
            return response()->json(['message'=>'This email belongs to more than one school. Select the school you want to enter.','school_choices'=>$matches->map(fn($u)=>['id'=>$u->school_id,'name'=>$u->school?->name])->values()],409);
        }
        $user=$matches->first();
        if(!$user) throw ValidationException::withMessages(['email'=>['The provided credentials are incorrect.']]);
        if($user->status==='disabled') throw ValidationException::withMessages(['email'=>['This account has been disabled. Contact your school admin.']]);
        if($user->status==='pending') throw ValidationException::withMessages(['email'=>['This account is awaiting approval from your school admin.']]);
        $school=null; $isBillingLock=false;
        if($user->school_id){
            $school=School::whereKey($user->school_id)->select('id','is_active','deactivation_reason')->first();
            if($school) $school=$subscriptionService->enforceLiveExpiry($school);
            $billingReasons=['trial_expired','subscription_expired']; $canManageBilling=$user->hasRole('proprietor')||$user->hasRole('principal');
            $isBillingLock=$school && in_array($school->deactivation_reason,$billingReasons,true);
            $isBlocked=$school && !$school->is_active && !($canManageBilling&&$isBillingLock);
            if($isBlocked && $user->hasRole('proprietor')){
                $activeBranchId=$user->accessibleSchools()->where('schools.id','!=',$school->id)->where('schools.is_active',true)->value('schools.id');
                if($activeBranchId){$user->update(['school_id'=>$activeBranchId]);$school=School::find($activeBranchId);$isBlocked=false;}
            }
            if($isBlocked){$messages=['trial_expired'=>'Your free trial has ended. Subscribe to keep access.','subscription_expired'=>'Your subscription has lapsed. Renew to regain access.']; throw ValidationException::withMessages(['email'=>[$messages[$school->deactivation_reason]??'Your school has been disabled. Please contact your proprietor or principal.']]);}
        }
        // Patch 18: passwords created before the hashing cost was lowered are quietly re-saved at the
        // current cost on their next successful login (a one-time extra write per user). Never blocks login.
        try { if(Hash::needsRehash($user->password)) { $user->forceFill(['password'=>$v['password']])->save(); } } catch(\Throwable $e) { report($e); }
        $token=$user->createToken($v['device_name']??$request->userAgent()??'unknown-device')->plainTextToken;
        if($user->school_id) $auditLogs->record($request,'login','User logged in successfully.',['role'=>$user->getRoleNames()->values()->all()]);
        // Same payload as /auth/me, so the app can skip its follow-up request after login.
        return response()->json(array_merge($authPayload->forUser($user),['token'=>$token]));
    }
}
