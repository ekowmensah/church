-- Register recent Communication and denomination actions in canonical RBAC.
-- Preserve existing grants as separate permissions; runtime checks no longer rely
-- on edit_church or hard-coded admin/cash-checker bypasses for these actions.
START TRANSACTION;
INSERT INTO permission_categories(name,slug,description,icon,sort_order,is_active)
SELECT 'Communication','communication','Announcements, noticeboard, chat and feedback.','fas fa-comments',45,1
WHERE NOT EXISTS(SELECT 1 FROM permission_categories WHERE name='Communication');

INSERT INTO permissions(name,permission_code,`group`,category_id,permission_type,is_system,requires_context,risk_level,sort_order,is_active,description)
SELECT 'manage_announcements','manage_announcements','Communication',category.id,'action',1,1,'standard',10,1,'Manage written church announcements, publishing, editing and archiving.'
FROM permission_categories category WHERE category.name='Communication'
AND NOT EXISTS(SELECT 1 FROM permissions WHERE name='manage_announcements');

INSERT INTO permissions(name,permission_code,`group`,category_id,permission_type,is_system,requires_context,risk_level,sort_order,is_active,description)
SELECT 'manage_noticeboard','manage_noticeboard','Communication',category.id,'action',1,1,'standard',20,1,'Manage noticeboard posters, uploads, scheduling and archiving.'
FROM permission_categories category WHERE category.name='Communication'
AND NOT EXISTS(SELECT 1 FROM permissions WHERE name='manage_noticeboard');

INSERT INTO permissions(name,permission_code,`group`,category_id,permission_type,is_system,requires_context,risk_level,sort_order,is_active,description)
SELECT 'view_communication_feedback','view_communication_feedback','Communication',category.id,'action',1,1,'sensitive',40,1,'Read member feedback conversations in authorized churches.'
FROM permission_categories category WHERE category.name='Communication'
AND NOT EXISTS(SELECT 1 FROM permissions WHERE name='view_communication_feedback');

INSERT INTO permissions(name,permission_code,`group`,category_id,permission_type,is_system,requires_context,risk_level,sort_order,is_active,description)
SELECT 'respond_communication_feedback','respond_communication_feedback','Communication',category.id,'action',1,1,'sensitive',41,1,'Reply to member feedback and change its resolution status.'
FROM permission_categories category WHERE category.name='Communication'
AND NOT EXISTS(SELECT 1 FROM permissions WHERE name='respond_communication_feedback');

INSERT INTO permissions(name,permission_code,`group`,category_id,permission_type,is_system,requires_context,risk_level,sort_order,is_active,description)
SELECT 'edit_cash_denominations','edit_cash_denominations','Payments',category.id,'action',1,1,'financial',140,1,'Edit own unchecked cash denomination submissions. Super Admin corrections remain audited.'
FROM permission_categories category WHERE category.name='Payments'
AND NOT EXISTS(SELECT 1 FROM permissions WHERE name='edit_cash_denominations');

INSERT INTO permissions(name,permission_code,`group`,category_id,permission_type,is_system,requires_context,risk_level,sort_order,is_active,description)
SELECT 'delete_cash_denominations','delete_cash_denominations','Payments',category.id,'action',1,1,'financial',141,1,'Delete own unchecked cash denomination submissions with an audit snapshot.'
FROM permission_categories category WHERE category.name='Payments'
AND NOT EXISTS(SELECT 1 FROM permissions WHERE name='delete_cash_denominations');

INSERT INTO permissions(name,permission_code,`group`,category_id,permission_type,is_system,requires_context,risk_level,sort_order,is_active,description)
SELECT 'check_cash_denominations','check_cash_denominations','Payments',category.id,'action',1,1,'financial',142,1,'Mark church-scoped denomination submissions as checked and lock cashier changes.'
FROM permission_categories category WHERE category.name='Payments'
AND NOT EXISTS(SELECT 1 FROM permissions WHERE name='check_cash_denominations');

INSERT INTO permissions(name,permission_code,`group`,category_id,permission_type,is_system,requires_context,risk_level,sort_order,is_active,description)
SELECT 'view_cash_denomination_history','view_cash_denomination_history','Payments',category.id,'action',1,1,'sensitive',143,1,'View previous denomination versions within existing cashier and church review scopes.'
FROM permission_categories category WHERE category.name='Payments'
AND NOT EXISTS(SELECT 1 FROM permissions WHERE name='view_cash_denomination_history');

INSERT INTO permission_context_policies(permission_id,context_type,context_key,is_active)
SELECT id,'church','church_id',1 FROM permissions WHERE name IN ('manage_announcements','manage_noticeboard','view_communication_feedback','respond_communication_feedback','edit_cash_denominations','delete_cash_denominations','check_cash_denominations','view_cash_denomination_history')
ON DUPLICATE KEY UPDATE is_active=VALUES(is_active);

CREATE TEMPORARY TABLE recent_feature_permission_map(source_name VARCHAR(100),target_name VARCHAR(100)) COLLATE=utf8mb4_general_ci;
INSERT INTO recent_feature_permission_map VALUES
('edit_church','manage_announcements'),
('edit_church','manage_noticeboard'),
('view_feedback_report','view_communication_feedback'),
('view_feedback_report','respond_communication_feedback'),
('payment_statistics','edit_cash_denominations'),
('payment_statistics','delete_cash_denominations'),
('payment_statistics','view_cash_denomination_history'),
('view_cash_analysis_review','view_cash_denomination_history');

INSERT IGNORE INTO role_permissions(role_id,permission_id,granted_by,expires_at,conditions,is_active)
SELECT grant_row.role_id,target.id,grant_row.granted_by,grant_row.expires_at,grant_row.conditions,grant_row.is_active
FROM role_permissions grant_row JOIN permissions source ON source.id=grant_row.permission_id
JOIN recent_feature_permission_map mapping ON mapping.source_name=source.name
JOIN permissions target ON target.name=mapping.target_name
ORDER BY grant_row.is_active DESC, grant_row.expires_at IS NULL DESC, grant_row.expires_at DESC;
INSERT IGNORE INTO user_permissions(user_id,permission_id,allowed,reason,granted_by_user_id,expires_at,is_active)
SELECT grant_row.user_id,target.id,grant_row.allowed,'Preserved from previous feature access.',grant_row.granted_by_user_id,grant_row.expires_at,grant_row.is_active
FROM user_permissions grant_row JOIN permissions source ON source.id=grant_row.permission_id
JOIN recent_feature_permission_map mapping ON mapping.source_name=source.name
JOIN permissions target ON target.name=mapping.target_name
ORDER BY grant_row.is_active DESC,grant_row.allowed ASC;
DROP TEMPORARY TABLE recent_feature_permission_map;

-- Cash checkers previously used a serving-role bypass. Give that same access
-- an explicit, editable system role with tracked serving-role assignment sources.
INSERT INTO roles(name,description,parent_id,level,is_system,is_active)
SELECT 'Cash Checker','Church-scoped cash review and denomination checking.',NULL,5,1,1
WHERE NOT EXISTS(SELECT 1 FROM roles WHERE name='Cash Checker');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT role.id,permission.id FROM roles role CROSS JOIN permissions permission
WHERE role.name IN ('ADMIN','Cash Checker')
AND permission.name IN ('view_cash_analysis_review','check_cash_denominations','view_cash_denomination_history');
INSERT IGNORE INTO role_of_serving_access_mappings(role_of_serving_id,access_role_id,is_active)
SELECT serving.id,role.id,1 FROM roles_of_serving serving CROSS JOIN roles role
WHERE UPPER(TRIM(serving.name)) IN ('CASH CHECKER','CASH CHECKERS') AND role.name='Cash Checker';
INSERT IGNORE INTO user_roles(user_id,role_id,is_primary,is_active)
SELECT DISTINCT account.id,role.id,0,1 FROM users account
JOIN member_roles_of_serving member_role ON member_role.member_id=account.member_id
JOIN role_of_serving_access_mappings mapping ON mapping.role_of_serving_id=member_role.role_id AND mapping.is_active=1
JOIN roles role ON role.id=mapping.access_role_id AND role.name='Cash Checker' AND role.is_active=1
WHERE account.status='active';
INSERT IGNORE INTO user_role_sources(user_role_id,source_type,role_of_serving_id)
SELECT assignment.id,'role_of_serving',member_role.role_id FROM user_roles assignment
JOIN roles role ON role.id=assignment.role_id AND role.name='Cash Checker'
JOIN users account ON account.id=assignment.user_id AND account.status='active'
JOIN member_roles_of_serving member_role ON member_role.member_id=account.member_id
JOIN role_of_serving_access_mappings mapping ON mapping.role_of_serving_id=member_role.role_id AND mapping.access_role_id=role.id AND mapping.is_active=1
WHERE assignment.is_active=1;

INSERT INTO menu_items(permission_name,label,icon,url,menu_group,sort_order,is_active)
SELECT seed.permission_name,seed.label,seed.icon,seed.url,'Communication',seed.sort_order,1
FROM (
 SELECT 'manage_announcements' AS permission_name,'Announcements' AS label,'fas fa-bullhorn' AS icon,'views/church_communications.php?type=announcement' AS url,10 AS sort_order
 UNION ALL SELECT 'manage_noticeboard','Noticeboard','fas fa-thumbtack','views/church_communications.php?type=notice',20
 UNION ALL SELECT 'view_communication_feedback','Feedbacks','fas fa-comment-dots','views/communication_feedback.php',40
) seed WHERE NOT EXISTS(SELECT 1 FROM menu_items existing WHERE existing.url=seed.url);
UPDATE menu_items SET permission_name='manage_announcements' WHERE url='views/church_communications.php?type=announcement';
UPDATE menu_items SET permission_name='manage_noticeboard' WHERE url='views/church_communications.php?type=notice';
UPDATE menu_items SET permission_name='view_communication_feedback' WHERE url='views/communication_feedback.php';
COMMIT;
