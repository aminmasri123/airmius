const fs=require('fs');const root='.tools/logistics-release/';const p=root+'app/Console/Commands/CreateDatabaseBackup.php';let s=fs.readFileSync(p,'utf8').replace("'--set-gtid-purged=OFF'", "'--loose-set-gtid-purged=OFF'");fs.writeFileSync(p,s);
const wf=root+'.github/workflows/hostinger-deploy.yml';s=fs.readFileSync(wf,'utf8');const anchor='          trap cleanup EXIT\n';if(!s.includes(anchor))throw Error('Missing anchor');s=s.replace(anchor,()=>anchor+`          # Update only the schema-independent backup command before backing up the old release.
          scp -i ~/.ssh/deploy_key -P "$SSH_PORT" -o BatchMode=yes -o StrictHostKeyChecking=yes \\
            release/app/Console/Commands/CreateDatabaseBackup.php \\
            "$SSH_USER@$SSH_HOST:$WEB_ROOT/app/Console/Commands/CreateDatabaseBackup.php"
`);fs.writeFileSync(wf,s);
