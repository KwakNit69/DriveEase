-- Fresh installations only: role names used by the authorization layer.
INSERT IGNORE INTO
  roles (role_name)
VALUES
  ('Administrator'),
  ('Staff'),
  ('Customer');
