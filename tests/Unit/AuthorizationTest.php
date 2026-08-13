<?php

namespace Tests\Unit;

use App\Http\Middleware\EnsureUserIsAdmin;
use App\Models\Ad;
use App\Models\User;
use App\Policies\AdPolicy;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    /**
     * Check that the policy allows an ad owner and an admin.
     */
    public function test_ad_policy_allows_owner_or_admin(): void
    {
        $owner = (new User(['role' => 'user']))->forceFill(['id' => 1]);
        $otherUser = (new User(['role' => 'user']))->forceFill(['id' => 2]);
        $admin = (new User(['role' => 'admin']))->forceFill(['id' => 3]);
        $ad = new Ad(['user_id' => 1]);
        $policy = new AdPolicy;

        $this->assertTrue($policy->view($owner, $ad));
        $this->assertTrue($policy->update($admin, $ad));
        $this->assertTrue($policy->delete($admin, $ad));
        $this->assertFalse($policy->update($otherUser, $ad));
    }

    /**
     * Check that the middleware blocks a normal user.
     */
    public function test_admin_middleware_blocks_a_normal_user(): void
    {
        $request = Request::create('/test');
        $request->setUserResolver(fn (): User => new User(['role' => 'user']));

        $this->expectException(HttpException::class);

        (new EnsureUserIsAdmin)->handle($request, fn () => response('ok'));
    }
}
