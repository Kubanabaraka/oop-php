"""Run only against the disposable database started by the test harness."""
import http.cookiejar, os, re, subprocess, time, urllib.request, urllib.parse, urllib.error
assert os.environ.get('MLMS_ISOLATED_TEST') == '1', 'Requires isolated test database'
server = subprocess.Popen(['php', '-S', '127.0.0.1:8016', '-t', 'app'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
base = 'http://127.0.0.1:8016/'
jar = http.cookiejar.CookieJar()
client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
def request(path, values=None):
    try:
        response=client.open(base+path, None if values is None else urllib.parse.urlencode(values).encode())
    except urllib.error.HTTPError as ex:
        return ex.code, ex.read().decode()
    return response.status, response.read().decode()
def token(html): return re.search(r'name="csrf" value="([a-f0-9]+)"', html)[1]
def check(condition, name):
    assert condition, name
    print('PASS', name)
try:
    for _ in range(40):
        try:
            status,html=request('auth.php');break
        except urllib.error.URLError: time.sleep(.1)
    check(status==200 and 'A warm welcome.' in html, 'auth renders')
    check(request('auth.php', {'action':'login','csrf':'bad'})[0]==403,'auth rejects invalid CSRF')
    check('A warm welcome.' in request('customers_dashboard.php')[1],'customer directory requires authentication')
    _,html=request('auth.php')
    fields=dict(action='register',csrf=token(html),legal_name='Integration Firm',registration_number='TEST-HTTP',email='owner@example.test',address='Kigali, Gasabo',phone='+250781112233',password='Only-for-isolated-test-42')
    status,html=request('auth.php',fields)
    check(status==200 and 'Integration Firm' in html and 'Super Admin workspace' in html,'firm and admin registration creates authenticated workspace')
    check(request('customers_dashboard.php',dict(action='create',csrf=token(html)))[0]==403,'Super Admin cannot create customer')
    # Exercise the CLI provisioning utility against the disposable firm's ID.
    firm_id = subprocess.check_output(['php', '-r', 'require "app/autoload.php"; echo \\MLMS\\Core\\Database::configured()->connection()->query("SELECT id FROM firms WHERE registration_number=\'TEST-HTTP\'")->fetchColumn();'], text=True).strip()
    provision_env = dict(os.environ, MLMS_MANAGER_PASSWORD=fields['password'])
    subprocess.run(['php','app/console/create_manager.php',firm_id,'manager@example.test','+250781112234'],env=provision_env,check=True)
    _,html=request('customers_dashboard.php')
    request('customers_dashboard.php',dict(action='logout',csrf=token(html)))
    _,html=request('auth.php')
    _,html=request('auth.php',dict(action='login',csrf=token(html),identifier='manager@example.test',password=fields['password'],role='Customer'))
    check('Manager workspace' in html,'login uses database role, ignoring submitted role')
    values=dict(action='create',csrf=token(html),name='Jean Test',email='jean@example.test',phone='+250781234567',dob='1990-08-12',physicalAddress='Kigali, Gasabo',nid='1199080012345678')
    _,html=request('customers_dashboard.php',values)
    check('Customer registered.' in html and 'Jean Test' in html,'manager creates customer')
    customer_id=re.search(r'<tr data-id="(\d+)"',html)[1]
    values.update(action='update',id=customer_id,csrf=token(html),name='Jean Updated')
    _,html=request('customers_dashboard.php',values)
    check('Customer details updated.' in html and 'Jean Updated' in html,'manager edits customer')
    _,html=request('customers_dashboard.php',dict(action='kyc',id=customer_id,csrf=token(html),kyc_status='verified'))
    check('KYC review status updated.' in html and '✓ Verified' in html,'manual KYC updates')
    _,html=request('customers_dashboard.php',dict(action='delete',id=customer_id,csrf=token(html)))
    check('Customer deleted.' in html and 'Jean Updated' not in html,'manager deletes customer')
    _,html=request('customers_dashboard.php',dict(action='logout',csrf=token(html)))
    check('A warm welcome.' in html,'logout clears access')
    _,html=request('customers_dashboard.php')
    check('A warm welcome.' in html,'unauthenticated dashboard redirects to login')
    # Customer identities are independent of company staff accounts.
    _,html=request('auth.php')
    personal=dict(action='register_customer',csrf=token(html),name='Aline Portal',email='aline@example.test',phone='+250788123456',nid='1199580023456789',dob='1995-08-21',physicalAddress='Kigali, Kicukiro',password=fields['password'],role='Manager')
    _,html=request('auth.php',personal)
    check('Customer workspace' in html and 'Choose a firm' in html,'customer signup creates personal dashboard regardless of submitted role')
    check('Customer workspace' in request('customers_dashboard.php')[1],'customer cannot open company directory')
    check(request('customer_dashboard.php',dict(action='select_firm',csrf='bad',firm_id=firm_id))[0]==403,'firm selection requires CSRF')
    _,html=request('customer_dashboard.php')
    _,html=request('customer_dashboard.php',dict(action='select_firm',csrf=token(html),firm_id=999999))
    check('This firm is not available.' in html,'forged firm selection rejected')
    _,html=request('customer_dashboard.php',dict(action='select_firm',csrf=token(html),firm_id=firm_id))
    check('Firm selected.' in html and 'Pending KYC review' in html,'firm selection creates pending customer membership')
    _,html=request('customer_dashboard.php',dict(action='select_firm',csrf=token(html),firm_id=firm_id))
    def scalar(sql):
        import json
        code='require "app/autoload.php"; echo \\MLMS\\Core\\Database::configured()->connection()->query('+json.dumps(sql)+')->fetchColumn();'
        return subprocess.check_output(['php','-r',code],text=True).strip()
    check(scalar("SELECT count(*) FROM customers WHERE email='aline@example.test'")=='1','repeated selection does not duplicate customer')
    customer_client=client
    client=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    _,html=request('auth.php')
    _,html=request('auth.php',dict(action='login',csrf=token(html),identifier='manager@example.test',password=fields['password']))
    check('Aline Portal' in html,'selected firm sees customer in its directory')
    check('Manager workspace' in request('customer_dashboard.php')[1],'staff cannot access personal customer portal')
    request('customers_dashboard.php',dict(action='logout',csrf=token(html)))
    _,html=request('auth.php')
    other=dict(fields,csrf=token(html),legal_name='Second Firm',registration_number='SECOND-HTTP',email='second@example.test',phone='+250781112235')
    _,html=request('auth.php',other)
    check('Aline Portal' not in html,'unselected firm cannot see customer identity')
    second_id=scalar("SELECT id FROM firms WHERE registration_number='SECOND-HTTP'")
    client=customer_client
    _,html=request('customer_dashboard.php')
    _,html=request('customer_dashboard.php',dict(action='select_firm',csrf=token(html),firm_id=second_id))
    check('Second Firm' in html and scalar("SELECT count(*) FROM customers WHERE email='aline@example.test'")=='2','customer can connect to a second firm')
    # Simulate a staff KYC review, then verify customer identity changes invalidate it.
    subprocess.run(['php','-r', 'require "app/autoload.php"; \\MLMS\\Core\\Database::configured()->connection()->exec("UPDATE customers SET kyc_status=\'verified\' WHERE email=\'aline@example.test\'");'],check=True)
    profile_values=dict(personal,action='save_profile',csrf=token(html),name='Aline Updated',user_id='999999',kyc_status='verified')
    _,html=request('customer_dashboard.php',profile_values)
    check('Your profile was saved.' in html and 'Aline Updated' in html,'customer updates own profile using authenticated account')
    check(scalar("SELECT count(*) FROM customers WHERE email='aline@example.test' AND kyc_status='pending'")=='2','identity changes reset KYC across connected firms, ignoring submitted KYC')
    _,html=request('customer_dashboard.php',dict(action='logout',csrf=token(html)))
    _,html=request('auth.php')
    _,html=request('auth.php',dict(action='login',csrf=token(html),identifier=personal['phone'],password=fields['password'],role='Super Admin'))
    check('Customer workspace' in html and 'Aline Updated' in html,'shared phone login routes by stored Customer role')
    check('Selected lending firm</p><p class="font-bold mt-3">Second Firm' in html,'selected firm survives logout and login')
    _,html=request('auth.php')
    check('Customer workspace' in html,'signed-in auth route redirects to appropriate dashboard')
    check('Customer workspace' in request('index.php')[1],'site entry routes signed-in customers correctly')
    request('customer_dashboard.php',dict(action='logout',csrf=token(html)))
    _,html=request('auth.php')
    second_person=dict(personal,csrf=token(html),name='Eric Private',email='eric-private@example.test',phone='+250788123457',nid='1198870034567890')
    _,html=request('auth.php',second_person)
    # Seed a staff-created record; a matching NID must never confer ownership.
    import json
    sql="INSERT INTO customers(firm_id,name,email,phone,nid,dob,physicaladdress) VALUES ("+firm_id+",'Staff record','staff-record@example.test','+250788123457','1198870034567890','1988-07-04','Kigali')"
    subprocess.run(['php','-r','require "app/autoload.php"; \\MLMS\\Core\\Database::configured()->connection()->exec('+json.dumps(sql)+');'],check=True)
    _,html=request('customer_dashboard.php',dict(action='select_firm',csrf=token(html),firm_id=firm_id))
    check('Contact its staff to arrange account linking.' in html,'matching NID does not claim staff-created record')
    check(scalar("SELECT count(*) FROM customers WHERE email='staff-record@example.test' AND user_id IS NOT NULL")=='0','existing record ownership remains unchanged')
    check('Aline Updated' not in html,'personal dashboard does not expose another customer profile')
finally:
    server.terminate();server.wait()
