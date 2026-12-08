const Title = ({ Icon, title }: { Icon: any, title: string }) => {
    return (
        <>
            <div className="bp3d-panel-icon">
                {Icon ? <Icon size={16} /> : ""} {title}
            </div>
        </>
    );
};

export default Title;