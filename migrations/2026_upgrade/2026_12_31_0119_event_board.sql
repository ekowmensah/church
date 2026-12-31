-- Poster-based Event Board reuses the existing Events module and ownership.
START TRANSACTION;
INSERT INTO permissions(name,permission_code,`group`,category_id,permission_type,is_system,requires_context,risk_level,sort_order,is_active,description)
SELECT 'view_event_board','view_event_board','Communication',category.id,'action',1,1,'standard',25,1,
       'View church-scoped event posters, dates, venues and past events. Event creation and editing retain their existing permissions.'
FROM permission_categories category WHERE category.name='Communication'
AND NOT EXISTS(SELECT 1 FROM permissions WHERE name='view_event_board');

INSERT INTO permission_context_policies(permission_id,context_type,context_key,is_active)
SELECT id,'church','church_id',1 FROM permissions WHERE name='view_event_board'
ON DUPLICATE KEY UPDATE is_active=VALUES(is_active);

INSERT IGNORE INTO role_permissions(role_id,permission_id,granted_by,expires_at,conditions,is_active)
SELECT grant_row.role_id,target.id,grant_row.granted_by,grant_row.expires_at,grant_row.conditions,grant_row.is_active
FROM role_permissions grant_row JOIN permissions source ON source.id=grant_row.permission_id AND source.name='view_event_list'
JOIN permissions target ON target.name='view_event_board';
INSERT IGNORE INTO user_permissions(user_id,permission_id,allowed,reason,granted_by_user_id,expires_at,is_active)
SELECT grant_row.user_id,target.id,grant_row.allowed,'Preserved from Events viewing access.',grant_row.granted_by_user_id,grant_row.expires_at,grant_row.is_active
FROM user_permissions grant_row JOIN permissions source ON source.id=grant_row.permission_id AND source.name='view_event_list'
JOIN permissions target ON target.name='view_event_board';

INSERT INTO menu_items(permission_name,label,icon,url,menu_group,sort_order,is_active)
SELECT 'view_event_board','Event Board','fas fa-calendar-alt','views/event_board.php','Communication',25,1
WHERE NOT EXISTS(SELECT 1 FROM menu_items WHERE url='views/event_board.php');
COMMIT;
