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
        // Fix (MED-03): role is set with forceFill now that it is not fillable.
        $owner = (new User)->forceFill(['id' => 1, 'role' => 'user']);
        $otherUser = (new User)->forceFill(['id' => 2, 'role' => 'user']);
        $admin = (new User)->forceFill(['id' => 3, 'role' => 'admin']);
        $ad = new Ad(['user_id' => 1]);
        $policy = new AdPolicy;

        $this->assertTrue($policy->view($owner, $ad));
        $this->assertFalse($policy->update($otherUser, $ad));

        // Fix (DRY-05): admin access moved out of the three duplicated method
        // bodies into a before() hook. Gate runs before() ahead of the ability,
        // so the admin grant is asserted there rather than on update()/delete(),
        // which now answer the ownership question only.
        $this->assertTrue($policy->before($admin));
        $this->assertNull($policy->before($owner));
        $this->assertFalse($policy->update($admin, $ad));
    }

    /**
     * Check that the middleware blocks a normal user.
     */
    public function test_admin_middleware_blocks_a_normal_user(): void
    {
        $request = Request::create('/test');
        $request->setUserResolver(fn (): User => (new User)->forceFill(['role' => 'user']));

        $this->expectException(HttpException::class);

        (new EnsureUserIsAdmin)->handle($request, fn () => response('ok'));
    }
}
